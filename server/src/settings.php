<?php
/**
 * Nastavení: výchozí hodnoty z config.php, přepsatelné v adminu (tabulka settings).
 */
declare(strict_types=1);

/**
 * Nastavení editovatelná v adminu: klíč => [popisek, typ].
 * Typy: text, phrases (seznam po řádcích), float, time, coord, bool (zaškrtávátko), ms (milisekundy 500–5000),
 * gain (zesílení 1–8).
 */
const EDITABLE_SETTINGS = [
    'ASSISTANT_NAME' => ['Jméno asistenta', 'text'],
    'WAKE_PHRASES'   => ['Oslovení (každé na nový řádek)', 'phrases'],
    'WAKE_GRAMMAR'   => ['Oslovení pro rozpoznávač – slovy, která model zná (každé na nový řádek)', 'phrases'],
    'WAKE_THRESHOLD' => ['Práh záložní fuzzy shody (0–1)', 'float'],
    'WAKE_NOISE_SUPPRESSION' => ['Potlačení šumu mikrofonu (z dálky může spolknout i hlas – výchozí vypnuto)', 'bool'],
    'WAKE_MIN_CONF'  => ['Jistota pro oslovení (0–1, nižší = citlivější, ale víc planých poplachů; výchozí 0,6)', 'float'],
    'WAKE_MIC_GAIN'  => ['Zesílení mikrofonu pro oslovení (1–8, výchozí 1)', 'gain'],
    'WAKE_PARTIAL'   => ['Stačí část oslovení („ahoj chytrý…“) – citlivější, ale planě reaguje i na „ahoj, chytrá holko“', 'bool'],
    'VOICE_SILENCE_MS' => ['Pauza v řeči, po které Chytrolín přestane poslouchat (ms, výchozí 1500)', 'ms'],
    'VOICE_DEBUG'    => ['Ladění poslechu: ukládat nahrávky dotazů na 3 dny a ukázat je v Asistentovi', 'bool'],
    'NIGHT_START'    => ['Noční režim od (HH:MM)', 'time'],
    'NIGHT_END'      => ['Noční režim do (HH:MM)', 'time'],
    'CITY_NAME'      => ['Město (název pro zobrazení)', 'text'],
    'LATITUDE'       => ['Zeměpisná šířka', 'coord'],
    'LONGITUDE'      => ['Zeměpisná délka', 'coord'],
];

/** Výchozí hodnoty pro nastavení, která ve starším config.php chybějí. */
const SETTING_DEFAULTS = [
    'VOICE_SILENCE_MS' => 1500,
    'WAKE_NOISE_SUPPRESSION' => false,
    'WAKE_MIN_CONF' => 0.6,
    'WAKE_MIC_GAIN' => 1,
    'WAKE_PARTIAL' => false,
];

function setting(string $key): mixed
{
    static $cache = null;
    if ($cache === null) {
        $cache = [];
        try {
            foreach (db_all('SELECT name, value FROM settings') as $row) {
                $cache[$row['name']] = json_decode($row['value'], true);
            }
        } catch (Throwable $e) {
            // Bez DB jedeme na hodnotách z configu
            app_log('warning', 'Nelze načíst nastavení: ' . $e->getMessage());
        }
    }
    return array_key_exists($key, $cache) ? $cache[$key] : config($key, SETTING_DEFAULTS[$key] ?? null);
}

function setting_save(string $key, mixed $value): void
{
    db_query(
        'INSERT INTO settings (name, value, updated_at) VALUES (?, ?, ?)
         ON DUPLICATE KEY UPDATE value = VALUES(value), updated_at = VALUES(updated_at)',
        [$key, json_encode($value, JSON_UNESCAPED_UNICODE), db_datetime(now())]
    );
}

/**
 * Ověří a převede hodnotu z formuláře. Vrací [hodnota, chyba|null].
 */
function setting_parse(string $key, string $raw): array
{
    $type = EDITABLE_SETTINGS[$key][1] ?? 'text';
    $raw = trim($raw);
    switch ($type) {
        case 'phrases':
            $list = array_values(array_filter(array_map('trim', preg_split('/\R/u', $raw) ?: [])));
            return $list ? [$list, null] : [null, 'Zadejte aspoň jedno oslovení.'];
        case 'float':
            $v = filter_var(str_replace(',', '.', $raw), FILTER_VALIDATE_FLOAT);
            return ($v !== false && $v >= 0 && $v <= 1) ? [$v, null] : [null, 'Práh musí být číslo 0–1.'];
        case 'coord':
            $v = filter_var(str_replace(',', '.', $raw), FILTER_VALIDATE_FLOAT);
            return ($v !== false && abs($v) <= 180) ? [$v, null] : [null, 'Neplatná souřadnice.'];
        case 'bool':
            return [in_array($raw, ['1', 'on', 'true'], true), null];
        case 'gain':
            $v = filter_var(str_replace(',', '.', $raw), FILTER_VALIDATE_FLOAT);
            return ($v !== false && $v >= 1 && $v <= 8) ? [$v, null] : [null, 'Zesílení musí být číslo 1–8.'];
        case 'ms':
            $v = filter_var($raw, FILTER_VALIDATE_INT);
            return ($v !== false && $v >= 500 && $v <= 5000) ? [$v, null] : [null, 'Zadejte číslo 500–5000.'];
        case 'time':
            return preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $raw) ? [$raw, null] : [null, 'Čas zadejte jako HH:MM.'];
        default:
            return $raw !== '' && mb_strlen($raw) <= 100 ? [$raw, null] : [null, 'Hodnota nesmí být prázdná.'];
    }
}

/** Konfigurace předávaná tabletu (nic tajného!). */
function client_config(): array
{
    return [
        'version'            => app_version(),
        'assistantName'      => (string) setting('ASSISTANT_NAME'),
        'wakePhrases'        => (array) setting('WAKE_PHRASES'),
        'wakeThreshold'      => (float) setting('WAKE_THRESHOLD'),
        'wakeGrammar'        => array_values(array_map('strval', (array) (setting('WAKE_GRAMMAR') ?? []))),
        'wakeNoiseSuppression' => (bool) (setting('WAKE_NOISE_SUPPRESSION') ?? false),
        'wakeMinConf'        => (float) (setting('WAKE_MIN_CONF') ?? 0.6),
        'wakeGain'           => (float) (setting('WAKE_MIC_GAIN') ?? 1),
        'wakePartial'        => (bool) (setting('WAKE_PARTIAL') ?? false),
        'cityName'           => (string) setting('CITY_NAME'),
        'nightStart'         => (string) setting('NIGHT_START'),
        'nightEnd'           => (string) setting('NIGHT_END'),
        'idleHomeSeconds'    => (int) config('IDLE_HOME_SECONDS', 120),
        'screensaverSeconds' => (int) config('SCREENSAVER_SECONDS', 300),
        'voiceSilenceMs'     => (int) (setting('VOICE_SILENCE_MS') ?: 1500),
        'voiceDebug'         => (bool) setting('VOICE_DEBUG'),
        'naturalVoice'       => function_exists('tts_enabled') && tts_enabled(),
        'background'         => is_file(storage_path('backgrounds/background.jpg')) ? (string) filemtime(storage_path('backgrounds/background.jpg')) : null,
        'cityLat'            => (float) setting('LATITUDE'),
        'cityLon'            => (float) setting('LONGITUDE'),
    ];
}
