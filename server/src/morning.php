<?php
/**
 * Ranní pozdrav: při prvním dotyku dne Chytrolín přivítá mámu a řekne, co ji dnes čeká –
 * datum a svátek, počasí, kalendář, narozeniny v příštích dnech, nové fotky od rodiny, nákup a zajímavost dne.
 * Když AI nebo internet nejede, pozdrav se poskládá jen z toho, co je k dispozici.
 */
declare(strict_types=1);

const MORNING_FROM_HOUR = 5;
const MORNING_UPCOMING_DAYS = 7;
/** Předložka a 4. pád dne v týdnu („ve středu“). */
const CZ_WEEKDAY_ACC = ['v pondělí', 'v úterý', 've středu', 've čtvrtek', 'v pátek', 'v sobotu', 'v neděli'];

function cz_plural(int $n, string $one, string $few, string $many): string
{
    $a = abs($n);
    return $a === 1 ? $one : ($a >= 2 && $a <= 4 ? $few : $many);
}

/** 3 → „3 stupně“, −1 → „minus 1 stupeň“, 0 → „nula stupňů“. */
function temp_words(?int $t): ?string
{
    if ($t === null) {
        return null;
    }
    if ($t === 0) {
        return 'nula stupňů';
    }
    return ($t < 0 ? 'minus ' : '') . abs($t) . ' ' . cz_plural($t, 'stupeň', 'stupně', 'stupňů');
}

/** Předložka k času: „ve 14:30“, „v 9:00“. */
function time_prep(string $hhmm): string
{
    $h = (int) explode(':', $hhmm)[0];
    return (in_array($h, [2, 3, 4, 12, 13, 14, 20, 21, 22, 23], true) ? 've ' : 'v ') . $hhmm;
}

function morning_greeting_word(int $hour): string
{
    return match (true) {
        $hour < 4 => 'Dobrý večer',
        $hour < 10 => 'Dobré ráno',
        $hour < 12 => 'Dobré dopoledne',
        $hour < 18 => 'Dobrý den',
        default => 'Dobrý večer',
    };
}

/** Byl už dnes pozdrav? (tablet se ptá při prvním dotyku) */
function morning_done_today(): bool
{
    $done = setting('MORNING_DONE');
    return is_array($done) && ($done['date'] ?? '') === now()->format('Y-m-d');
}

function morning_mark_done(): void
{
    setting_save('MORNING_DONE', ['date' => now()->format('Y-m-d'), 'at' => now()->format('c')]);
}

/**
 * Souhrn pro tablet: sections = karty na displeji, speech = text k přečtení.
 */
function morning_brief(): array
{
    $now = now();
    $today = $now->setTime(0, 0);
    $hello = morning_greeting_word((int) $now->format('G'));
    $speech = [$hello . '!'];
    $sections = [];

    // Den a svátek
    $day = day_info($today);
    $dayLine = 'Dnes je ' . $day['weekday'] . ' ' . $day['label'];
    if ($day['holiday']) {
        $dayLine .= ', státní svátek – ' . $day['holiday'];
    }
    $speech[] = $dayLine . ($day['names'] ? ' a svátek má ' . $day['names'] . '.' : '.');
    $sections['day'] = ['weekday' => $day['weekday'], 'label' => $day['label'], 'names' => $day['names'], 'holiday' => $day['holiday']];

    // Počasí
    try {
        $w = weather_get();
    } catch (Throwable $e) {
        $w = null;
    }
    if ($w && !empty($w['current'])) {
        $d0 = $w['daily'][0] ?? null;
        $line = 'Venku je teď ' . temp_words($w['current']['temp'] ?? null);
        if ($d0 && $d0['max'] !== null) {
            $line .= ', přes den ' . ($d0['max'] > ($w['current']['temp'] ?? $d0['max']) ? 'až ' : '') . temp_words($d0['max']);
        }
        $line .= ', ' . mb_strtolower((string) ($d0['text'] ?? $w['current']['text'] ?? '')) . '.';
        if ($d0 && ($d0['precip_prob'] ?? 0) >= 60) {
            $line .= ' Vezmi si deštník, nejspíš bude pršet.';
        }
        $speech[] = $line;
        $sections['weather'] = ['temp' => $w['current']['temp'] ?? null, 'icon' => $w['current']['icon'] ?? null,
            'text' => $d0['text'] ?? $w['current']['text'] ?? '', 'max' => $d0['max'] ?? null, 'min' => $d0['min'] ?? null,
            'precip_prob' => $d0['precip_prob'] ?? null];
    }

    // Kalendář dnes
    $events = [];
    try {
        $events = events_on($today);
    } catch (Throwable $e) {
        app_log('error', 'Ranní pozdrav – kalendář: ' . $e->getMessage());
    }
    $sections['events'] = array_map(static fn ($o) => ['title' => $o['title'], 'time' => $o['all_day'] ? null : substr($o['start'], 11, 5)], $events);
    if ($events) {
        $parts = array_map(static fn ($o) => $o['all_day'] ? $o['title'] : time_prep(substr($o['start'], 11, 5)) . ' ' . $o['title'], $events);
        $speech[] = 'V kalendáři máš dnes: ' . implode(', ', $parts) . '.';
    } else {
        $speech[] = 'V kalendáři dnes nic nemáš.';
    }

    // Narozeniny a výročí v příštích dnech (opakované události)
    $upcoming = [];
    try {
        foreach (event_occurrences($today->modify('+1 day'), $today->modify('+' . MORNING_UPCOMING_DAYS . ' days')) as $o) {
            if ($o['recurrence'] !== 'yearly') {
                continue;
            }
            $date = new DateTimeImmutable($o['occurrence_date']);
            $days = (int) $today->diff($date)->days;
            $when = $days === 1 ? 'zítra' : ($days === 2 ? 'pozítří' : CZ_WEEKDAY_ACC[(int) $date->format('N') - 1]);
            $upcoming[] = ['title' => $o['title'], 'when' => $when, 'days' => $days];
        }
    } catch (Throwable $e) {
        app_log('error', 'Ranní pozdrav – výročí: ' . $e->getMessage());
    }
    if ($upcoming) {
        $speech[] = 'Nezapomeň: ' . implode(', ', array_map(static fn ($u) => $u['when'] . ' ' . $u['title'], $upcoming)) . '.';
    }
    $sections['upcoming'] = $upcoming;

    // Nové fotky od rodiny od minulého pozdravu (nejvýš za 2 dny)
    $last = setting('MORNING_DONE');
    $since = is_array($last) && !empty($last['at']) ? new DateTimeImmutable($last['at']) : $now->modify('-1 day');
    $since = max($since, $now->modify('-2 days'));
    $photos = db_all('SELECT uploader FROM photos WHERE hidden = 0 AND added_at > ?', [db_datetime($since)]);
    if ($photos) {
        $n = count($photos);
        $who = array_values(array_unique(array_filter(array_column($photos, 'uploader'))));
        $speech[] = 'Od rodiny ' . cz_plural($n, 'přibyla', 'přibyly', 'přibylo') . " $n " . cz_plural($n, 'nová fotka', 'nové fotky', 'nových fotek')
            . ($who ? ' – posílá ' . implode(' a ', array_slice($who, 0, 3)) : '') . '. Najdeš je v Rodině.';
    }
    $sections['photos'] = count($photos);

    // Nákupní seznam
    $open = count(array_filter(shopping_list(), static fn ($i) => !$i['done']));
    if ($open) {
        $speech[] = "Na nákupním seznamu máš $open " . cz_plural($open, 'věc', 'věci', 'věcí') . '.';
    }
    $sections['shopping'] = $open;

    // Zajímavost dne
    $fact = fact_of_day();
    if ($fact) {
        $speech[] = 'A zajímavost na dnešek: ' . $fact['text'];
    }
    $sections['fact'] = $fact;

    return ['title' => $hello, 'speech' => implode(' ', $speech), 'sections' => $sections, 'done' => morning_done_today()];
}
