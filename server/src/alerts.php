<?php
/**
 * Upozornění (odpočty a budíky): „upozorni mě za 10 minut“, „za 4 hodiny“, „ve 20:00 vezmi léky“.
 * Na rozdíl od událostí v kalendáři se nastaví hned (bez potvrzování), na tabletu běží viditelný
 * odpočet a v čase zazvoní budík, který se musí odkliknout. Může jich běžet víc najednou.
 */
declare(strict_types=1);

const ALERTS_MAX_ACTIVE = 20;
const ALERTS_MAX_MINUTES = 7 * 24 * 60;
const ALERTS_SNOOZE_MINUTES = 5;
const ALERTS_SHOW_MISSED_HOURS = 12;   // zmeškané (tablet byl vypnutý) se ukážou nejvýš 12 h zpětně

/** Aktivní upozornění pro tablet (nezrušená, i ta, která právě zvoní). */
function alerts_active(): array
{
    $now = now();
    if (random_int(1, 50) === 1) { // úklid starých
        db_query('DELETE FROM alerts WHERE dismissed_at IS NOT NULL AND dismissed_at < ?', [db_datetime($now->modify('-7 days'))]);
    }
    $rows = db_all('SELECT * FROM alerts WHERE dismissed_at IS NULL AND due_at >= ? ORDER BY due_at, id',
        [db_datetime($now->modify('-' . ALERTS_SHOW_MISSED_HOURS . ' hours'))]);
    return array_map('alert_public', $rows);
}

function alert_public(array $r): array
{
    $due = new DateTimeImmutable($r['due_at']);
    return [
        'id' => (int) $r['id'],
        'label' => $r['label'],
        'due' => $due->getTimestamp() * 1000,  // ms, pro odpočet na tabletu
        'time' => $due->format('G:i'),
        'when' => alert_when_text($due, now()),
    ];
}

/** Kdy zazvoní, česky: „za 10 minut (ve 14:35)“, „ve 20:00“, „zítra v 7:00“. */
function alert_when_text(DateTimeImmutable $due, DateTimeImmutable $now): string
{
    $mins = (int) ceil(($due->getTimestamp() - $now->getTimestamp()) / 60);
    $at = (in_array((int) $due->format('G'), [2, 3, 4, 12, 13, 14, 20, 21, 22, 23], true) ? 've ' : 'v ') . $due->format('G:i');
    $days = (int) $now->setTime(0, 0)->diff($due->setTime(0, 0))->format('%r%a');
    if ($days === 1) {
        return 'zítra ' . $at;
    }
    if ($days > 1) {
        return cz_weekday($due) . ' ' . cz_date($due) . ' ' . $at;
    }
    if ($mins > 0 && $mins < 12 * 60) {
        return 'za ' . alert_minutes_text($mins) . " ($at)";
    }
    return $at;
}

function alert_minutes_text(int $m): string
{
    if ($m >= 60) {
        $h = intdiv($m, 60);
        $rest = $m % 60;
        $hText = $h === 1 ? 'hodinu' : ($h < 5 ? "$h hodiny" : "$h hodin");
        return $rest ? "$hText a " . alert_minutes_text($rest) : $hText;
    }
    return $m === 1 ? 'minutu' : ($m < 5 ? "$m minuty" : "$m minut");
}

/**
 * Čas zazvonění z parametrů nástroje / tabletu. Vrací [DateTimeImmutable|null, chyba|null].
 * in_minutes = za kolik minut; at = „HH:MM“ (+ volitelně date „RRRR-MM-DD“). Čas, který dnes už byl, = zítra.
 */
function alert_due_from(array $args, DateTimeImmutable $now): array
{
    if (isset($args['in_minutes']) && $args['in_minutes'] !== '' && $args['in_minutes'] !== null) {
        $m = filter_var($args['in_minutes'], FILTER_VALIDATE_INT);
        if ($m === false || $m < 1 || $m > ALERTS_MAX_MINUTES) {
            return [null, 'Počet minut musí být 1 až ' . ALERTS_MAX_MINUTES . '.'];
        }
        return [$now->modify("+$m minutes"), null];
    }
    $at = trim((string) ($args['at'] ?? ''));
    if (!preg_match('/^([01]?\d|2[0-3]):([0-5]\d)$/', $at, $mm)) {
        return [null, 'Zadej in_minutes, nebo at ve tvaru HH:MM.'];
    }
    $date = trim((string) ($args['date'] ?? ''));
    if ($date !== '') {
        $d = DateTimeImmutable::createFromFormat('!Y-m-d', $date, $now->getTimezone());
        if (!$d) {
            return [null, 'Datum musí být RRRR-MM-DD.'];
        }
        $due = $d->setTime((int) $mm[1], (int) $mm[2]);
        if ($due <= $now) {
            return [null, 'Ten čas už byl.'];
        }
    } else {
        $due = $now->setTime((int) $mm[1], (int) $mm[2]);
        if ($due <= $now) {
            $due = $due->modify('+1 day');
        }
    }
    if ($due->getTimestamp() - $now->getTimestamp() > ALERTS_MAX_MINUTES * 60) {
        return [null, 'Upozornění jde nastavit nejvýš týden dopředu – na delší dobu použij kalendář.'];
    }
    return [$due, null];
}

/** Přidá upozornění. Vrací [řádek pro tablet|null, chyba|null]. */
function alert_add(array $args, string $source = 'voice'): array
{
    $now = now();
    [$due, $err] = alert_due_from($args, $now);
    if ($err) {
        return [null, $err];
    }
    $active = (int) db_one('SELECT COUNT(*) AS n FROM alerts WHERE dismissed_at IS NULL AND due_at >= ?', [db_datetime($now)])['n'];
    if ($active >= ALERTS_MAX_ACTIVE) {
        return [null, 'Upozornění je moc najednou (' . ALERTS_MAX_ACTIVE . '). Nejdřív nějaké zruš.'];
    }
    $label = mb_substr(trim(preg_replace('/\s+/u', ' ', (string) ($args['label'] ?? ''))), 0, 150);
    db_query('INSERT INTO alerts (label, due_at, source, created_at) VALUES (?, ?, ?, ?)',
        [$label, db_datetime($due), $source, db_datetime($now)]);
    $row = db_one('SELECT * FROM alerts WHERE id = ?', [(int) db()->lastInsertId()]);
    return [alert_public($row), null];
}

function alert_dismiss(int $id): bool
{
    return db_query('UPDATE alerts SET dismissed_at = ? WHERE id = ? AND dismissed_at IS NULL', [db_datetime(now()), $id])->rowCount() > 0;
}

/** Odložit o pár minut (zvoní znovu). */
function alert_snooze(int $id, int $minutes = ALERTS_SNOOZE_MINUTES): bool
{
    $minutes = max(1, min(60, $minutes));
    return db_query('UPDATE alerts SET due_at = ?, snoozes = snoozes + 1 WHERE id = ? AND dismissed_at IS NULL',
        [db_datetime(now()->modify("+$minutes minutes")), $id])->rowCount() > 0;
}
