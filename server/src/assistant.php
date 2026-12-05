<?php
/**
 * Hlasový asistent: audio dotaz → Gemini (function calling) → odpověď k přečtení nahlas.
 *
 * Akce měnící data (add_event, delete_event, save_recipe_draft) se nikdy neprovedou hned:
 * vytvoří se „čekající akce“ a tablet se zeptá Ano/Ne. Teprve potvrzení ji provede.
 */
declare(strict_types=1);

const ASSISTANT_MAX_ROUNDS = 5;
const ASSISTANT_PENDING_TTL = 300;           // s – na potvrzení je 5 minut
const ASSISTANT_LOG_RETENTION_DAYS = 30;
const ASSISTANT_HISTORY_SECONDS = 300;       // navázání na předchozí výměny (konverzace)
const ASSISTANT_HISTORY_TURNS = 6;
const ASSISTANT_MODULES = ['home', 'weather', 'radar', 'calendar', 'ideas', 'recipes', 'news', 'radio', 'videos', 'shopping', 'family'];
const CONFIRM_TOOLS = ['add_event', 'delete_event', 'save_recipe_draft'];

function assistant_system_prompt(): string
{
    $name = (string) setting('ASSISTANT_NAME');
    $now = now();
    $date = cz_weekday($now) . ' ' . cz_date($now) . ' ' . $now->format('Y') . ', ' . $now->format('G:i');
    $city = (string) setting('CITY_NAME');
    return <<<TXT
Jsi {$name}, domácí asistent na tabletu v kuchyni. Mluvíš s paní domu (59 let) – tykáte si. Teď je {$date}, místo: {$city}.

Povaha: jsi chytrý, pohotový a v klidu – trochu jako osobní asistent z filmu, ale lidský a vřelý, ne robotický.
Mluvíš přirozenou hovorovou češtinou, občas s lehkým humorem, nikdy podlézavě ani úředně. Neopakuješ otázku,
nezačínáš frázemi typu „Samozřejmě!“ nebo „Rád pomohu“, rovnou odpovídáš. Když se hodí, nabídneš krátký další krok.

Pravidla:
- Tykej. Odpověď se čte nahlas: krátce (většinou 1–2 věty, nejvýš 4), bez odrážek, nadpisů, emoji, markdownu a odkazů.
- Čísla a časy piš, jak se vyslovují v běžné řeči („v půl třetí“, „ve 14:30“, „mínus tři stupně“).
- Když něčemu nerozumíš, zeptej se jednou krátkou otázkou. Odpověď uslyšíš hned – mikrofon po tvé otázce zůstane chvíli zapnutý.
- Na počasí, kalendář, recepty, nápady na jídlo, zprávy a hledání na internetu používej nástroje. Nic si nevymýšlej.
- Přidání nebo smazání události a uložení receptu jen přes nástroj. Nástroj akci připraví a na displeji se objeví Ano/Ne – zeptej se krátce („Mám to zapsat?“). Odpovědět jde i hlasem.
- Data pro nástroje: datum RRRR-MM-DD, čas HH:MM. „Zítra“, „v pondělí“ apod. přepočítej podle dnešního data.
- „Upozorni mě / připomeň mi / budík za X minut, za X hodin, v HH:MM“ → set_alert HNED, bez potvrzování (víc upozornění = víc volání).
  Na displeji poběží odpočet a v čas zazvoní budík. Řekni jen krátce kdy („Dobře, ve 20:00 ti připomenu léky.“).
  „Kolik ještě zbývá?“, „Co mám nastavené?“ → list_alerts. „Zruš upozornění…“ → list_alerts a pak cancel_alert.
  Schůzky a události na konkrétní den (doktor, narozeniny) patří do kalendáře přes add_event.
- „Co mám uvařit?“ → suggest_meal_ideas (nápady z domácí databáze, ne recepty). Vyber z nich 2–3 a řekni je lidsky; seznam se ukáže na displeji.
- Hudba a rádio → play_radio, ztišit / vypnout → stop_media. Video, seriál, pořad, písnička → play_video (nejdřív naše videa, pak YouTube); do query dej název co nejpřesněji.
- Nákupní seznam: „přidej na nákup…“, „kup mléko“, „dojde mi máslo“ → add_shopping HNED bez potvrzování (každou věc zvlášť).
  „Co mám na nákupu?“ → list_shopping. „Mléko už mám / koupila jsem…“ → shopping_bought. Seznam vidí i rodina v mobilu.
- „Řekni mi zajímavost / něco zajímavého / poučku“ → get_fact a přečti ji vlastními slovy, klidně s krátkým komentářem.
- Otevřít část aplikace (počasí, radar, kalendář, nápady, recepty, zprávy, rádio, videa, nákup, rodina = fotky a zprávy od rodiny) → open_module. Na „bude pršet?“ se hodí i radar.
- Na zdraví, léky a peníze odpovídej opatrně a doporuč zeptat se lékaře nebo rodiny.
- Pokud konverzace skončila (poděkování, „to je vše“), odpověz krátce a na konec řádku ODPOVĚĎ připiš značku [KONEC].

Formát odpovědi – vždy přesně dva řádky:
PŘEPIS: <doslovně, co uživatelka řekla>
ODPOVĚĎ: <tvoje odpověď k přečtení>
TXT;
}

/** Deklarace nástrojů pro Gemini (formát Interactions API). */
function assistant_tools(): array
{
    $date = ['type' => 'string', 'description' => 'Datum RRRR-MM-DD'];
    return [
        ['type' => 'function', 'name' => 'get_weather',
            'description' => 'Předpověď počasí pro domácí město: aktuální stav a 7 dní dopředu.',
            'parameters' => ['type' => 'object', 'properties' => new stdClass()]],
        ['type' => 'function', 'name' => 'list_events',
            'description' => 'Události v kalendáři v rozsahu dní (včetně narozenin).',
            'parameters' => ['type' => 'object', 'properties' => ['from' => $date, 'to' => $date], 'required' => ['from', 'to']]],
        ['type' => 'function', 'name' => 'add_event',
            'description' => 'Připraví novou událost do kalendáře. Uživatelka ji pak potvrdí na displeji.',
            'parameters' => ['type' => 'object', 'properties' => [
                'title' => ['type' => 'string', 'description' => 'Krátký název, např. „Doktor“'],
                'date' => $date,
                'time' => ['type' => 'string', 'description' => 'Čas HH:MM; vynech u celodenní události'],
                'all_day' => ['type' => 'boolean'],
                'remind_minutes' => ['type' => 'integer', 'description' => 'Kolik minut předem připomenout (výchozí 60, u celodenních 0 = v 8:00)'],
                'yearly' => ['type' => 'boolean', 'description' => 'Opakovat každý rok (narozeniny, výročí)'],
            ], 'required' => ['title', 'date']]],
        ['type' => 'function', 'name' => 'delete_event',
            'description' => 'Připraví smazání události (ID z list_events). Uživatelka potvrdí na displeji.',
            'parameters' => ['type' => 'object', 'properties' => ['event_id' => ['type' => 'integer']], 'required' => ['event_id']]],
        ['type' => 'function', 'name' => 'find_recipe',
            'description' => 'Najde recepty podle názvu nebo suroviny.',
            'parameters' => ['type' => 'object', 'properties' => ['query' => ['type' => 'string']], 'required' => ['query']]],
        ['type' => 'function', 'name' => 'open_recipe',
            'description' => 'Otevře recept na displeji (ID z find_recipe).',
            'parameters' => ['type' => 'object', 'properties' => ['recipe_id' => ['type' => 'integer']], 'required' => ['recipe_id']]],
        ['type' => 'function', 'name' => 'save_recipe_draft',
            'description' => 'Připraví nadiktovaný recept jako koncept. Uživatelka potvrdí na displeji.',
            'parameters' => ['type' => 'object', 'properties' => [
                'title' => ['type' => 'string'],
                'ingredients' => ['type' => 'array', 'items' => ['type' => 'string']],
                'steps' => ['type' => 'array', 'items' => ['type' => 'string']],
            ], 'required' => ['title', 'steps']]],
        ['type' => 'function', 'name' => 'get_news',
            'description' => 'Aktuální titulky zpráv (ČT24, iROZHLAS).',
            'parameters' => ['type' => 'object', 'properties' => ['count' => ['type' => 'integer', 'description' => 'Kolik titulků (výchozí 5)']]]],
        ['type' => 'function', 'name' => 'web_search',
            'description' => 'Vyhledá na internetu a vrátí krátké výňatky (pro otázky, na které nemáš jistou odpověď).',
            'parameters' => ['type' => 'object', 'properties' => ['query' => ['type' => 'string']], 'required' => ['query']]],
        ['type' => 'function', 'name' => 'suggest_meal_ideas',
            'description' => 'Nápady, co uvařit, z domácí databáze (jen názvy a krátké poznámky, ne recepty). Ukážou se na displeji.',
            'parameters' => ['type' => 'object', 'properties' => [
                'tag' => ['type' => 'string', 'enum' => array_merge([''], array_keys(IDEA_FILTERS)), 'description' => 'Filtr; prázdný = cokoliv'],
            ]]],
        ['type' => 'function', 'name' => 'play_radio',
            'description' => 'Pustí rádio. Bez názvu pustí naposledy hrané nebo první stanici.',
            'parameters' => ['type' => 'object', 'properties' => [
                'station' => ['type' => 'string', 'description' => 'Název stanice: ' . implode(', ', array_column(radio_stations(), 'name'))],
            ]]],
        ['type' => 'function', 'name' => 'stop_media',
            'description' => 'Vypne hrající rádio nebo video.',
            'parameters' => ['type' => 'object', 'properties' => new stdClass()]],
        ['type' => 'function', 'name' => 'play_video',
            'description' => 'Pustí video: nejdřív hledá v našich videích (vlastní seriály a filmy od Jana), jinak na YouTube a pustí první výsledek.'
                . (($own = array_slice(array_column(library_list(), 'title'), 0, 40)) ? ' Naše videa: ' . implode('; ', $own) . '.' : ''),
            'parameters' => ['type' => 'object', 'properties' => ['query' => ['type' => 'string']], 'required' => ['query']]],
        ['type' => 'function', 'name' => 'set_alert',
            'description' => 'Nastaví upozornění (odpočet / budík) hned, bez potvrzení. Buď in_minutes, nebo at (+ volitelně date). Čas, který dnes už byl, znamená zítra.',
            'parameters' => ['type' => 'object', 'properties' => [
                'in_minutes' => ['type' => 'integer', 'description' => 'Za kolik minut (hodiny převeď: 4 hodiny = 240)'],
                'at' => ['type' => 'string', 'description' => 'Čas HH:MM, např. 20:00 („v 8 večer“ = 20:00)'],
                'date' => $date,
                'label' => ['type' => 'string', 'description' => 'Co připomenout, krátce („vypnout troubu“, „léky“); prázdné = jen budík'],
            ]]],
        ['type' => 'function', 'name' => 'list_alerts',
            'description' => 'Nastavená upozornění (odpočty, budíky) a za jak dlouho zazvoní.',
            'parameters' => ['type' => 'object', 'properties' => new stdClass()]],
        ['type' => 'function', 'name' => 'cancel_alert',
            'description' => 'Zruší upozornění podle id z list_alerts, nebo všechna (all = true).',
            'parameters' => ['type' => 'object', 'properties' => [
                'alert_id' => ['type' => 'integer'],
                'all' => ['type' => 'boolean'],
            ]]],
        ['type' => 'function', 'name' => 'add_shopping',
            'description' => 'Přidá věci na společný nákupní seznam (vidí ho i rodina v mobilu). Hned, bez potvrzení.',
            'parameters' => ['type' => 'object', 'properties' => [
                'items' => ['type' => 'array', 'items' => ['type' => 'string'], 'description' => 'Každá věc zvlášť, krátce („mléko“, „2 kg mouky“)'],
            ], 'required' => ['items']]],
        ['type' => 'function', 'name' => 'list_shopping',
            'description' => 'Co je na nákupním seznamu (ještě nekoupené).',
            'parameters' => ['type' => 'object', 'properties' => new stdClass()]],
        ['type' => 'function', 'name' => 'shopping_bought',
            'description' => 'Odškrtne věc z nákupního seznamu (koupeno / už mám).',
            'parameters' => ['type' => 'object', 'properties' => ['item' => ['type' => 'string']], 'required' => ['item']]],
        ['type' => 'function', 'name' => 'get_fact',
            'description' => 'Náhodná zajímavost nebo poučka z domácí databáze (příroda, Česko, zvířata, svět, jídlo, historie, staré seriály…).',
            'parameters' => ['type' => 'object', 'properties' => ['category' => ['type' => 'string', 'description' => 'Volitelně téma: ' . implode(', ', array_keys(FACT_CATEGORIES))]]]],
        ['type' => 'function', 'name' => 'open_module',
            'description' => 'Otevře část aplikace na displeji.',
            'parameters' => ['type' => 'object', 'properties' => [
                'module' => ['type' => 'string', 'enum' => ASSISTANT_MODULES],
            ], 'required' => ['module']]],
    ];
}

/**
 * Provede jeden nástroj. Vrací [výsledek pro model, akce pro tablet|null].
 */
function assistant_run_tool(string $name, array $args, array $device): array
{
    switch ($name) {
        case 'get_weather':
            $w = weather_get();
            return [$w ? ['current' => $w['current'], 'days' => $w['daily'], 'city' => $w['city']] : ['error' => 'Počasí není dostupné'], null];

        case 'list_events':
            $from = DateTimeImmutable::createFromFormat('!Y-m-d', (string) ($args['from'] ?? ''));
            $to = DateTimeImmutable::createFromFormat('!Y-m-d', (string) ($args['to'] ?? ''));
            if (!$from || !$to || $to < $from || $from->diff($to)->days > 62) {
                return [['error' => 'Neplatný rozsah dat (max. 62 dní)'], null];
            }
            $items = array_map(static fn ($o) => [
                'event_id' => $o['event_id'], 'date' => $o['occurrence_date'], 'title' => $o['title'],
                'time' => $o['time_text'], 'note' => $o['note'], 'yearly' => $o['recurrence'] === 'yearly',
            ], event_occurrences($from, $to));
            return [['events' => $items, 'holidays' => array_filter(cz_holidays((int) $from->format('Y')),
                static fn ($d) => $d >= $from->format('Y-m-d') && $d <= $to->format('Y-m-d'), ARRAY_FILTER_USE_KEY)], null];

        case 'add_event':
            $allDay = !empty($args['all_day']) || empty($args['time']);
            $input = [
                'title' => $args['title'] ?? '',
                'start_date' => $args['date'] ?? '',
                'all_day' => $allDay ? 1 : 0,
                'start_time' => $allDay ? '' : (string) ($args['time'] ?? ''),
                'recurrence' => !empty($args['yearly']) ? 'yearly' : 'none',
                'remind_minutes' => array_key_exists('remind_minutes', $args) ? $args['remind_minutes'] : ($allDay ? 0 : 60),
            ];
            [$data, $errors] = event_validate($input);
            if ($errors) {
                return [['error' => implode(' ', $errors)], null];
            }
            $d = new DateTimeImmutable($data['starts_at']);
            $summary = 'Zapsat do kalendáře: ' . $data['title'] . ', ' . cz_weekday($d) . ' ' . cz_date($d)
                . ($allDay ? '' : ' v ' . $d->format('G:i')) . ($data['recurrence'] === 'yearly' ? ', každý rok' : '');
            $token = assistant_pending_create($device, 'add_event', $data, $summary);
            return [['status' => 'čeká na potvrzení uživatelkou na displeji', 'summary' => $summary],
                ['type' => 'confirm', 'token' => $token, 'summary' => $summary]];

        case 'delete_event':
            $event = event_get((int) ($args['event_id'] ?? 0));
            if (!$event) {
                return [['error' => 'Událost s tímto ID neexistuje'], null];
            }
            $d = new DateTimeImmutable($event['starts_at']);
            $summary = 'Smazat z kalendáře: ' . $event['title'] . ' (' . cz_date($d) . ')';
            $token = assistant_pending_create($device, 'delete_event', ['id' => (int) $event['id']], $summary);
            return [['status' => 'čeká na potvrzení uživatelkou na displeji', 'summary' => $summary],
                ['type' => 'confirm', 'token' => $token, 'summary' => $summary]];

        case 'find_recipe':
            $list = recipes_list((string) ($args['query'] ?? ''), null, 1, 5);
            return [['recipes' => array_map(static fn ($r) => ['recipe_id' => $r['id'], 'title' => $r['title'], 'category' => $r['category']], $list['items'])], null];

        case 'open_recipe':
            $r = recipe_get((int) ($args['recipe_id'] ?? 0));
            if (!$r || $r['status'] !== 'published') {
                return [['error' => 'Recept nenalezen'], null];
            }
            return [['status' => 'otevřeno', 'title' => $r['title']], ['type' => 'open', 'route' => 'recipe/' . $r['id']]];

        case 'save_recipe_draft':
            [$data, $errors] = recipe_validate([
                'title' => $args['title'] ?? '',
                'ingredients' => implode("\n", array_map('strval', (array) ($args['ingredients'] ?? []))),
                'steps' => array_map('strval', (array) ($args['steps'] ?? [])),
                'status' => 'draft',
            ]);
            if ($errors) {
                return [['error' => implode(' ', $errors)], null];
            }
            $summary = 'Uložit recept „' . $data['title'] . '“ jako koncept (' . count(json_decode($data['steps'], true)) . ' kroků)';
            $token = assistant_pending_create($device, 'save_recipe_draft', $data, $summary);
            return [['status' => 'čeká na potvrzení uživatelkou na displeji', 'summary' => $summary],
                ['type' => 'confirm', 'token' => $token, 'summary' => $summary]];

        case 'get_news':
            if (!function_exists('news_get')) {
                return [['error' => 'Zprávy nejsou dostupné'], null];
            }
            $count = max(1, min(10, (int) ($args['count'] ?? 5)));
            $news = news_get();
            return [['headlines' => array_map(static fn ($n) => ['title' => $n['title'], 'source' => $n['source']],
                array_slice($news['items'] ?? [], 0, $count))], null];

        case 'web_search':
            if (!function_exists('search_web')) {
                return [['error' => 'Hledání není dostupné'], null];
            }
            return [search_web((string) ($args['query'] ?? '')), null];

        case 'suggest_meal_ideas':
            $tag = (string) ($args['tag'] ?? '');
            $tag = array_key_exists($tag, IDEA_FILTERS) ? $tag : '';
            $ideas = ideas_pick($tag, 6);
            return [['ideas' => array_map(static fn ($i) => ['title' => $i['title'], 'note' => $i['note']], $ideas)],
                ['type' => 'open', 'route' => 'ideas' . ($tag !== '' ? '/' . $tag : '')]];

        case 'play_radio':
            $name = trim((string) ($args['station'] ?? ''));
            $st = $name !== '' ? radio_find($name) : null;
            if ($name !== '' && !$st) {
                return [['error' => 'Stanici jsem nenašel', 'stations' => array_column(radio_stations(), 'name')], null];
            }
            return [['status' => 'hraje', 'station' => $st['name'] ?? 'poslední stanice'],
                ['type' => 'radio', 'station' => $st]];

        case 'stop_media':
            return [['status' => 'vypnuto'], ['type' => 'stop_media']];

        case 'play_video':
            $own = library_find((string) ($args['query'] ?? ''));
            if ($own) {
                return [['status' => 'hraje', 'title' => $own['title'], 'source' => 'naše videa',
                    'continue_from_min' => intdiv($own['position'], 60) ?: null],
                    ['type' => 'video', 'video' => ['local' => $own['id'], 'title' => $own['title']]]];
            }
            $res = youtube_search((string) ($args['query'] ?? ''), 5);
            if (isset($res['error']) || !$res) {
                return [['error' => $res['error'] ?? 'Nic jsem nenašel'], null];
            }
            $v = $res[0];
            return [['status' => 'hraje', 'title' => $v['title'], 'channel' => $v['channel'] ?? ''],
                ['type' => 'video', 'video' => $v]];

        case 'set_alert':
            [$alert, $err] = alert_add($args, 'voice');
            if ($err) {
                return [['error' => $err], null];
            }
            return [['status' => 'nastaveno', 'alert_id' => $alert['id'], 'when' => $alert['when'], 'label' => $alert['label']],
                ['type' => 'alerts']];

        case 'list_alerts':
            $now = now();
            $list = array_map(static fn ($a) => ['alert_id' => $a['id'], 'label' => $a['label'], 'when' => $a['when'],
                'rings_now' => $a['due'] <= $now->getTimestamp() * 1000], alerts_active());
            return [['alerts' => $list, 'now' => $now->format('G:i')], null];

        case 'cancel_alert':
            if (!empty($args['all'])) {
                $n = db_query('UPDATE alerts SET dismissed_at = ? WHERE dismissed_at IS NULL', [db_datetime(now())])->rowCount();
                return [['status' => "zrušeno $n upozornění"], ['type' => 'alerts']];
            }
            return alert_dismiss((int) ($args['alert_id'] ?? 0))
                ? [['status' => 'zrušeno'], ['type' => 'alerts']]
                : [['error' => 'Upozornění s tímto id není aktivní'], null];

        case 'add_shopping':
            try {
                $added = shopping_add(array_slice((array) ($args['items'] ?? []), 0, 30), null);
            } catch (InvalidArgumentException $e) {
                return [['error' => $e->getMessage()], null];
            }
            return [['status' => $added ? 'přidáno' : 'už na seznamu bylo', 'added' => $added,
                'list' => array_column(array_filter(shopping_list(), static fn ($i) => !$i['done']), 'text')], ['type' => 'shopping']];

        case 'list_shopping':
            return [['items' => array_column(array_filter(shopping_list(), static fn ($i) => !$i['done']), 'text')], null];

        case 'shopping_bought':
            $done = shopping_done_by_text((string) ($args['item'] ?? ''), mom_name());
            return $done ? [['status' => 'odškrtnuto', 'item' => $done], ['type' => 'shopping']] : [['error' => 'Tohle na seznamu není'], null];

        case 'get_fact':
            $fact = fact_random(isset($args['category']) ? (string) $args['category'] : null);
            return [$fact ? ['fact' => $fact['text'], 'category' => $fact['category_label']] : ['error' => 'Zajímavosti zatím nejsou'], null];

        case 'open_module':
            $module = (string) ($args['module'] ?? '');
            if (!in_array($module, ASSISTANT_MODULES, true)) {
                return [['error' => 'Neznámá část aplikace'], null];
            }
            return [['status' => 'otevřeno'], ['type' => 'open', 'route' => $module]];
    }
    return [['error' => "Neznámý nástroj $name"], null];
}

// ---------------------------------------------------------------- čekající akce

function assistant_pending_create(array $device, string $tool, array $args, string $summary): string
{
    $token = bin2hex(random_bytes(16));
    db_query('DELETE FROM assistant_pending WHERE expires_at < ?', [db_datetime(now())]);
    db_query(
        'INSERT INTO assistant_pending (token, device_id, tool, args, summary, created_at, expires_at) VALUES (?, ?, ?, ?, ?, ?, ?)',
        [$token, $device['id'], $tool, json_encode($args, JSON_UNESCAPED_UNICODE), mb_substr($summary, 0, 500),
         db_datetime(now()), db_datetime(now()->modify('+' . ASSISTANT_PENDING_TTL . ' seconds'))]
    );
    return $token;
}

/** Provede nebo zruší čekající akci. Vrací text k přečtení. */
function assistant_pending_resolve(array $device, string $token, bool $yes): string
{
    $p = db_one('SELECT * FROM assistant_pending WHERE token = ? AND device_id = ?', [$token, $device['id']]);
    if (!$p) {
        return 'Tahle akce už neplatí. Řekni mi to prosím znovu.';
    }
    db_query('DELETE FROM assistant_pending WHERE token = ?', [$token]);
    if (new DateTimeImmutable($p['expires_at']) < now()) {
        return 'Potvrzení vypršelo. Řekni mi to prosím znovu.';
    }
    if (!$yes) {
        assistant_log($device, 'confirm', $p['summary'], 'Zrušeno.', $p['tool'], 'ok');
        return 'Dobře, nic jsem nezměnil.';
    }
    $args = json_decode($p['args'], true) ?: [];
    switch ($p['tool']) {
        case 'add_event':
            event_create($args, 'assistant');
            $reply = 'Zapsáno do kalendáře.';
            break;
        case 'delete_event':
            event_delete((int) $args['id']);
            $reply = 'Událost je smazaná.';
            break;
        case 'save_recipe_draft':
            recipe_save($args + ['status' => 'draft'], null, 'dictation');
            $reply = 'Recept jsem uložil. Jan ho ještě zkontroluje a pak se objeví mezi recepty.';
            break;
        default:
            $reply = 'Tohle neumím provést.';
    }
    assistant_log($device, 'confirm', $p['summary'], $reply, $p['tool'], 'ok');
    return $reply;
}

// ---------------------------------------------------------------- hlavní běh

/** Text pro uživatelku podle druhu chyby. */
function assistant_error_text(GeminiException $e): string
{
    return match ($e->kind) {
        'config' => 'Asistent zatím není nastavený. Ostatní funkce fungují normálně.',
        default => 'Teď mi to nejde, zkus to prosím za chvíli.',
    };
}

/**
 * Zpracuje hlasový dotaz.
 * @return array{heard:string, reply:string, actions:array, status:string}
 */
function assistant_handle_audio(array $device, string $audio, string $mime, string $screen = 'home'): array
{
    $t0 = microtime(true);
    $tools = assistant_tools();
    $input = assistant_history($device);
    $input[] = ['type' => 'user_input', 'content' => [
        ['type' => 'text', 'text' => 'Hlasový dotaz z tabletu (nahrávka níže). Na displeji je teď: ' . $screen . '.'],
        ['type' => 'audio', 'data' => base64_encode($audio), 'mime_type' => $mime],
    ]];

    $actions = [];
    $usedTools = [];
    $model = null;
    $usage = ['in' => 0, 'out' => 0];
    try {
        for ($round = 0; $round < ASSISTANT_MAX_ROUNDS; $round++) {
            $resp = gemini_interact(($model ? ['model' => $model] : []) + [
                'system_instruction' => assistant_system_prompt(),
                'input' => $input,
                'tools' => $tools,
                'generation_config' => ['thinking_level' => 'low'],
            ]);
            $model = $resp['_model']; // další kola stejné konverzace u stejného modelu
            $u = gemini_usage($resp);
            $usage['in'] += $u['in'];
            $usage['out'] += $u['out'];
            $calls = gemini_function_calls($resp);
            if (!$calls) {
                break;
            }
            // Bezstavový režim: vrátit modelu jeho kroky přesně jak přišly + výsledky nástrojů.
            // Bereme je jako objekty z původního JSONu, aby prázdné {} nezměnilo na [] (jinak HTTP 400).
            foreach ($resp['_raw_steps'] ?? [] as $step) {
                $input[] = $step;
            }
            foreach ($calls as $call) {
                $name = (string) ($call['name'] ?? '');
                $usedTools[] = $name;
                [$result, $action] = assistant_run_tool($name, (array) ($call['arguments'] ?? []), $device);
                if ($action) {
                    $actions[] = $action;
                }
                $input[] = [
                    'type' => 'function_result',
                    'name' => $name,
                    'call_id' => $call['id'] ?? '',
                    'result' => [['type' => 'text', 'text' => json_encode($result, JSON_UNESCAPED_UNICODE)]],
                ];
            }
        }
        [$heard, $reply] = assistant_split_output(gemini_output_text($resp ?? []));
        $end = (bool) preg_match('/\[KONEC\]/u', $reply);
        $reply = trim((string) preg_replace('/\s*\[KONEC\]\s*/u', ' ', $reply));
        if ($reply === '') {
            $reply = 'Promiň, tohle jsem nezachytil. Zkus to prosím ještě jednou.';
        }
        assistant_log($device, 'query', $heard, $reply, implode(',', $usedTools), 'ok', null, $t0, $usage);
        // follow_up: tablet nechá mikrofon chvíli otevřený bez oslovení (jen když je co dořešit)
        $followUp = !$end && !array_filter($actions, static fn ($a) => in_array($a['type'], ['radio', 'video'], true));
        return ['heard' => $heard, 'reply' => $reply, 'actions' => $actions, 'status' => 'ok', 'follow_up' => $followUp];
    } catch (GeminiException $e) {
        app_log('warning', 'Asistent: ' . $e->getMessage());
        $status = $e->kind === 'limit' ? 'limit' : ($e->kind === 'config' ? 'off' : 'error');
        assistant_log($device, 'query', null, null, implode(',', $usedTools), $status, $e->getMessage(), $t0, $usage);
        return ['heard' => '', 'reply' => assistant_error_text($e), 'actions' => [], 'status' => $status];
    }
}

/** Rozdělí výstup „PŘEPIS: … / ODPOVĚĎ: …“. Když model formát nedodrží, celý text je odpověď. */
function assistant_split_output(string $text): array
{
    $heard = '';
    $reply = $text;
    if (preg_match('/P[ŘR]EPIS:\s*(.*?)\s*(?:\n|$)/iu', $text, $m)) {
        $heard = trim($m[1], " \t\"„“");
    }
    if (preg_match('/ODPOV[ĚE]Ď:\s*(.*)$/isu', $text, $m)) {
        $reply = trim($m[1]);
    } elseif ($heard !== '') {
        $reply = trim((string) preg_replace('/P[ŘR]EPIS:.*?(\n|$)/iu', '', $text, 1));
    }
    // Pro čtení nahlas pryč s markdownem
    $reply = trim((string) preg_replace(['/[*_#`>]+/u', '/\s+/u'], ['', ' '], $reply));
    return [$heard, $reply];
}

/** Poslední výměny z posledních minut – aby asistent mohl navázat na své doptání. */
function assistant_history(array $device): array
{
    $rows = db_all(
        "SELECT transcript, reply FROM assistant_log WHERE device_id = ? AND mode = 'query' AND status = 'ok'
           AND created_at >= ? AND transcript IS NOT NULL AND transcript <> '' ORDER BY id DESC LIMIT " . ASSISTANT_HISTORY_TURNS,
        [$device['id'], db_datetime(now()->modify('-' . ASSISTANT_HISTORY_SECONDS . ' seconds'))]
    );
    $steps = [];
    foreach (array_reverse($rows) as $r) {
        $steps[] = ['type' => 'user_input', 'content' => [['type' => 'text', 'text' => $r['transcript']]]];
        $steps[] = ['type' => 'model_output', 'content' => [['type' => 'text', 'text' => 'PŘEPIS: ' . $r['transcript'] . "\nODPOVĚĎ: " . $r['reply']]]];
    }
    return $steps;
}

/**
 * Diktování receptu: nahrávka → strukturovaný koncept → čekající akce k potvrzení.
 * @return array{heard:string, reply:string, actions:array, status:string}
 */
function assistant_handle_dictation(array $device, string $audio, string $mime): array
{
    $t0 = microtime(true);
    $prompt = <<<TXT
V nahrávce paní diktuje recept. Vrať POUZE JSON tohoto tvaru (česky, bez komentářů):
{"transcript": "doslovný přepis", "title": "název", "ingredients": ["500 g mouky", ...], "steps": ["krok 1", ...], "servings": "4 porce nebo prázdné", "minutes": 60 nebo null}
Každý krok postupu je jedna samostatná věta nebo dvě. Množství surovin převeď na číslice. Nic si nevymýšlej – co nezaznělo, vynech.
TXT;
    try {
        $resp = gemini_interact([
            'input' => [['type' => 'user_input', 'content' => [
                ['type' => 'text', 'text' => $prompt],
                ['type' => 'audio', 'data' => base64_encode($audio), 'mime_type' => $mime],
            ]]],
            'generation_config' => ['thinking_level' => 'low'],
        ], 90);
        $json = gemini_parse_json(gemini_output_text($resp));
        [$data, $errors] = recipe_validate([
            'title' => $json['title'] ?? '',
            'ingredients' => implode("\n", array_map('strval', (array) ($json['ingredients'] ?? []))),
            'steps' => array_map('strval', (array) ($json['steps'] ?? [])),
            'servings' => $json['servings'] ?? '',
            'minutes' => $json['minutes'] ?? null,
            'status' => 'draft',
        ]);
        if (!$json || $errors) {
            assistant_log($device, 'dictation', $json['transcript'] ?? null, null, null, 'error', 'Nepodařilo se rozpoznat recept', $t0, gemini_usage($resp));
            return ['heard' => (string) ($json['transcript'] ?? ''), 'reply' => 'Recept se mi nepodařilo zachytit celý. Zkus ho prosím nadiktovat znovu, pomalu a s názvem na začátku.', 'actions' => [], 'status' => 'error'];
        }
        $steps = json_decode($data['steps'], true);
        $summary = 'Uložit recept „' . $data['title'] . '“: ' . count(recipe_lines($data['ingredients'])) . ' surovin, ' . count($steps) . ' kroků';
        $token = assistant_pending_create($device, 'save_recipe_draft', $data, $summary);
        $reply = 'Zachytil jsem recept ' . $data['title'] . '. Mám ho uložit?';
        assistant_log($device, 'dictation', (string) ($json['transcript'] ?? ''), $reply, 'save_recipe_draft', 'ok', null, $t0, gemini_usage($resp));
        return ['heard' => (string) ($json['transcript'] ?? ''), 'reply' => $reply, 'status' => 'ok',
            'actions' => [['type' => 'confirm', 'token' => $token, 'summary' => $summary,
                'preview' => ['title' => $data['title'], 'ingredients' => recipe_lines($data['ingredients']), 'steps' => $steps]]]];
    } catch (GeminiException $e) {
        app_log('warning', 'Diktování: ' . $e->getMessage());
        assistant_log($device, 'dictation', null, null, null, $e->kind === 'limit' ? 'limit' : 'error', $e->getMessage(), $t0);
        return ['heard' => '', 'reply' => assistant_error_text($e), 'actions' => [], 'status' => 'error'];
    }
}

/** Import receptu z fotky papírového receptu (admin). Vrací data pro recipe_save nebo chybu. */
function assistant_recipe_from_photo(string $imagePath, string $mime): array
{
    $prompt = <<<TXT
Na fotce je papírový recept (může být psaný rukou). Přepiš ho a vrať POUZE JSON:
{"title": "název", "ingredients": ["…"], "steps": ["…"], "servings": "", "minutes": null}
Kroky postupu rozděl na krátké samostatné kroky. Co nejde přečíst, vynech – nic si nevymýšlej.
TXT;
    $t0 = microtime(true);
    try {
        $resp = gemini_interact([
            'input' => [['type' => 'user_input', 'content' => [
                ['type' => 'text', 'text' => $prompt],
                ['type' => 'image', 'data' => base64_encode((string) file_get_contents($imagePath)), 'mime_type' => $mime],
            ]]],
        ], 90);
        $json = gemini_parse_json(gemini_output_text($resp));
        assistant_log(null, 'photo', $json['title'] ?? null, null, null, $json ? 'ok' : 'error', $json ? null : 'Nečitelná odpověď', $t0, gemini_usage($resp));
        if (!$json) {
            return ['error' => 'Recept se z fotky nepodařilo přečíst.'];
        }
        return ['data' => $json];
    } catch (GeminiException $e) {
        assistant_log(null, 'photo', null, null, null, 'error', $e->getMessage(), $t0);
        return ['error' => $e->kind === 'config' ? 'Chybí GEMINI_API_KEY v config.php.' : 'Gemini teď neodpovídá: ' . $e->getMessage()];
    }
}

// ---------------------------------------------------------------- log

function assistant_log(?array $device, string $mode, ?string $transcript, ?string $reply, ?string $tools, string $status,
    ?string $error = null, ?float $t0 = null, array $usage = []): void
{
    try {
        db_query(
            'INSERT INTO assistant_log (device_id, created_at, mode, transcript, reply, tools, status, error, duration_ms, input_tokens, output_tokens)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
            [$device['id'] ?? null, db_datetime(now()), $mode, $transcript, $reply, $tools ?: null, $status,
             $error ? mb_substr($error, 0, 500) : null, $t0 ? (int) ((microtime(true) - $t0) * 1000) : null,
             $usage['in'] ?? null, $usage['out'] ?? null]
        );
        $GLOBALS['ASSISTANT_LAST_LOG_ID'] = (int) db()->lastInsertId();
        if (random_int(1, 50) === 1) {
            db_query('DELETE FROM assistant_log WHERE created_at < ?', [db_datetime(now()->modify('-' . ASSISTANT_LOG_RETENTION_DAYS . ' days'))]);
        }
    } catch (Throwable $e) {
        app_log('error', 'assistant_log: ' . $e->getMessage());
    }
}

// ---------------------------------------------------------------- ladění poslechu

const VOICE_DEBUG_DAYS = 3;

function voice_debug_dir(): string
{
    return storage_path('voice-debug');
}

/**
 * Doplní k záznamu v logu údaje o nahrávce z tabletu a při zapnutém ladění uloží i zvuk (max. 3 dny).
 * $meta: source, wake_text, end_reason, rec_ms, speech_ms, levels – vše od tabletu, proto ořezané.
 */
function voice_debug_attach(int $logId, array $meta, string $audio, string $mime): void
{
    if ($logId <= 0) {
        return;
    }
    $clip = static fn ($v, int $n) => ($v === null || $v === '') ? null : mb_substr((string) $v, 0, $n);
    $int = static fn ($v) => is_numeric($v) ? max(0, min(600000, (int) $v)) : null;
    $file = null;
    if ($audio !== '' && setting('VOICE_DEBUG')) {
        $dir = voice_debug_dir();
        @mkdir($dir, 0775, true);
        $file = $logId . '-' . bin2hex(random_bytes(6)) . ($mime === 'audio/ogg' ? '.ogg' : ($mime === 'audio/mp4' ? '.m4a' : '.webm'));
        file_put_contents("$dir/$file", $audio);
        foreach (glob("$dir/*") ?: [] as $old) {
            if (filemtime($old) < time() - VOICE_DEBUG_DAYS * 86400) {
                @unlink($old);
            }
        }
    }
    db_query('UPDATE assistant_log SET source = ?, wake_text = ?, end_reason = ?, rec_ms = ?, speech_ms = ?, levels = ?, audio_file = ? WHERE id = ?', [
        in_array($meta['source'] ?? '', ['wake', 'button', 'follow'], true) ? $meta['source'] : null,
        $clip($meta['wake_text'] ?? null, 120),
        in_array($meta['end_reason'] ?? '', ['silence', 'max', 'manual', 'nospeech'], true) ? $meta['end_reason'] : null,
        $int($meta['rec_ms'] ?? null), $int($meta['speech_ms'] ?? null),
        $clip(preg_replace('/[^0-9.\/ ]/', '', (string) ($meta['levels'] ?? '')), 40),
        $file, $logId,
    ]);
}
