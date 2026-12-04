<?php
/**
 * Kalendář: události, opakování (ročně) a připomínky.
 *
 * Uložení:
 *  - časovaná událost: starts_at = datum + čas, ends_at = konec nebo NULL
 *  - celodenní:        starts_at = datum 00:00, ends_at = poslední den 00:00 nebo NULL
 *  - připomínka: remind_minutes předem; u celodenních se počítá od 8:00 daného dne
 */
declare(strict_types=1);

const ALL_DAY_REMIND_HOUR = 8;
const MAX_REMIND_MINUTES = 7 * 24 * 60;
const EVENT_SOURCES = ['admin', 'tablet', 'assistant', 'family'];

/**
 * Ověří vstup z formuláře nebo API.
 * Vstup: title, start_date (Y-m-d), all_day, start_time (H:i), end_date, end_time,
 *        recurrence (none|yearly), remind_minutes (prázdné = bez připomínky), note.
 * Vrací [data pro DB, pole chyb].
 */
function event_validate(array $in): array
{
    $errors = [];
    $title = trim((string) ($in['title'] ?? ''));
    if ($title === '') {
        $errors['title'] = 'Napište, co se bude dít.';
    } elseif (mb_strlen($title) > 150) {
        $errors['title'] = 'Název je moc dlouhý (max. 150 znaků).';
    }

    $allDay = !empty($in['all_day']) && $in['all_day'] !== '0';
    $startDate = DateTimeImmutable::createFromFormat('!Y-m-d', (string) ($in['start_date'] ?? ''));
    if (!$startDate) {
        $errors['start_date'] = 'Vyberte den.';
    }

    $start = $end = null;
    if ($startDate) {
        if ($allDay) {
            $start = $startDate;
            if (!empty($in['end_date'])) {
                $endDate = DateTimeImmutable::createFromFormat('!Y-m-d', (string) $in['end_date']);
                if (!$endDate || $endDate < $startDate) {
                    $errors['end_date'] = 'Poslední den nesmí být před prvním.';
                } elseif ($endDate > $startDate) {
                    $end = $endDate;
                }
            }
        } else {
            $time = (string) ($in['start_time'] ?? '');
            if (!preg_match('/^([01]?\d|2[0-3]):([0-5]\d)$/', $time)) {
                $errors['start_time'] = 'Vyberte čas.';
            } else {
                $start = new DateTimeImmutable($startDate->format('Y-m-d') . ' ' . $time);
                $endTime = (string) ($in['end_time'] ?? '');
                if ($endTime !== '') {
                    $endDay = !empty($in['end_date']) ? (string) $in['end_date'] : $startDate->format('Y-m-d');
                    $endDt = preg_match('/^([01]?\d|2[0-3]):([0-5]\d)$/', $endTime)
                        ? DateTimeImmutable::createFromFormat('!Y-m-d H:i', $endDay . ' ' . $endTime) : false;
                    if (!$endDt || $endDt <= $start) {
                        $errors['end_time'] = 'Konec musí být po začátku.';
                    } else {
                        $end = $endDt;
                    }
                }
            }
        }
    }

    $recurrence = ($in['recurrence'] ?? 'none') === 'yearly' ? 'yearly' : 'none';

    $remind = $in['remind_minutes'] ?? null;
    if ($remind === '' || $remind === null) {
        $remind = null;
    } else {
        $remind = filter_var($remind, FILTER_VALIDATE_INT);
        if ($remind === false || $remind < 0 || $remind > MAX_REMIND_MINUTES) {
            $errors['remind_minutes'] = 'Připomenutí může být nejvýš týden předem.';
            $remind = null;
        }
    }

    $note = trim((string) ($in['note'] ?? ''));
    if (mb_strlen($note) > 2000) {
        $errors['note'] = 'Poznámka je moc dlouhá.';
    }

    $data = [
        'title'          => $title,
        'note'           => $note === '' ? null : $note,
        'starts_at'      => $start ? db_datetime($start) : null,
        'ends_at'        => $end ? db_datetime($end) : null,
        'all_day'        => $allDay ? 1 : 0,
        'recurrence'     => $recurrence,
        'remind_minutes' => $remind,
    ];
    return [$data, $errors];
}

/** $createdBy = jméno z rodiny, které událost přidalo z mobilu (jinak null). */
function event_create(array $data, string $source, ?string $createdBy = null): int
{
    $source = in_array($source, EVENT_SOURCES, true) ? $source : 'admin';
    $now = db_datetime(now());
    db_query(
        'INSERT INTO events (title, note, starts_at, ends_at, all_day, recurrence, remind_minutes, source, created_by, created_at, updated_at)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)',
        [$data['title'], $data['note'], $data['starts_at'], $data['ends_at'], $data['all_day'],
         $data['recurrence'], $data['remind_minutes'], $source, $createdBy, $now, $now]
    );
    return (int) db()->lastInsertId();
}

function event_update(int $id, array $data): void
{
    db_query(
        'UPDATE events SET title = ?, note = ?, starts_at = ?, ends_at = ?, all_day = ?, recurrence = ?,
                remind_minutes = ?, updated_at = ? WHERE id = ?',
        [$data['title'], $data['note'], $data['starts_at'], $data['ends_at'], $data['all_day'],
         $data['recurrence'], $data['remind_minutes'], db_datetime(now()), $id]
    );
    // Změna času → připomínky se mají zobrazit znovu
    db_query('DELETE FROM reminders_sent WHERE event_id = ?', [$id]);
}

function event_delete(int $id): void
{
    db_query('DELETE FROM events WHERE id = ?', [$id]);
}

function event_get(int $id): ?array
{
    return db_one('SELECT * FROM events WHERE id = ?', [$id]);
}

/**
 * Výskyty událostí ve dnech $from..$to (včetně), seřazené.
 * Roční opakování se rozvine do jednotlivých let; 29. 2. v nepřestupném roce → 28. 2.
 */
function event_occurrences(DateTimeImmutable $from, DateTimeImmutable $to): array
{
    $rangeStart = $from->setTime(0, 0);
    $rangeEnd = $to->setTime(0, 0)->modify('+1 day'); // výlučně

    $rows = db_all(
        "SELECT * FROM events
         WHERE (recurrence = 'none' AND starts_at < ? AND COALESCE(ends_at, starts_at) >= ?)
            OR (recurrence = 'yearly' AND starts_at < ?)",
        [db_datetime($rangeEnd), db_datetime($rangeStart), db_datetime($rangeEnd)]
    );

    $out = [];
    foreach ($rows as $row) {
        $start = new DateTimeImmutable($row['starts_at']);
        $end = $row['ends_at'] ? new DateTimeImmutable($row['ends_at']) : null;
        if ($row['recurrence'] === 'yearly') {
            $origYear = (int) $start->format('Y');
            for ($y = max($origYear, (int) $rangeStart->format('Y') - 1); $y <= (int) $rangeEnd->format('Y'); $y++) {
                $occStart = event_shift_year($start, $y);
                $occEnd = $end ? $occStart->add($start->diff($end)) : null;
                if (event_overlaps($row, $occStart, $occEnd, $rangeStart, $rangeEnd)) {
                    $out[] = event_occurrence($row, $occStart, $occEnd);
                }
            }
        } elseif (event_overlaps($row, $start, $end, $rangeStart, $rangeEnd)) {
            $out[] = event_occurrence($row, $start, $end);
        }
    }

    usort($out, static fn ($a, $b) => [$a['start'], $a['all_day'] ? 0 : 1, $a['title']]
        <=> [$b['start'], $b['all_day'] ? 0 : 1, $b['title']]);
    return $out;
}

function event_shift_year(DateTimeImmutable $d, int $year): DateTimeImmutable
{
    $month = (int) $d->format('n');
    $day = (int) $d->format('j');
    if ($month === 2 && $day === 29 && !checkdate(2, 29, $year)) {
        $day = 28;
    }
    return $d->setDate($year, $month, $day);
}

function event_overlaps(array $row, DateTimeImmutable $s, ?DateTimeImmutable $e, DateTimeImmutable $rs, DateTimeImmutable $re): bool
{
    // Konec celodenní události je poslední den (včetně) → +1 den
    $effEnd = $e ? ($row['all_day'] ? $e->modify('+1 day') : $e) : ($row['all_day'] ? $s->modify('+1 day') : $s);
    return $s < $re && ($effEnd > $rs || $s >= $rs);
}

function event_occurrence(array $row, DateTimeImmutable $start, ?DateTimeImmutable $end): array
{
    $allDay = (bool) $row['all_day'];
    return [
        'event_id'        => (int) $row['id'],
        'occurrence_date' => $start->format('Y-m-d'),
        'title'           => $row['title'],
        'note'            => $row['note'],
        'all_day'         => $allDay,
        'start'           => $start->format('Y-m-d\TH:i'),
        'end'             => $end?->format('Y-m-d\TH:i'),
        'time_text'       => event_time_text($allDay, $start, $end),
        'recurrence'      => $row['recurrence'],
        'remind_minutes'  => $row['remind_minutes'] === null ? null : (int) $row['remind_minutes'],
        'source'          => $row['source'],
        'created_by'      => $row['created_by'] ?? null,
    ];
}

function event_time_text(bool $allDay, DateTimeImmutable $start, ?DateTimeImmutable $end): string
{
    if ($allDay) {
        return $end ? 'celý den, do ' . cz_date($end) : 'celý den';
    }
    $text = $start->format('G:i');
    if ($end) {
        $text .= $end->format('Y-m-d') === $start->format('Y-m-d')
            ? '–' . $end->format('G:i')
            : ' – ' . cz_date($end) . ' ' . $end->format('G:i');
    }
    return $text;
}

/** Výskyty v jednom dni (včetně vícedenních, které jím procházejí). */
function events_on(DateTimeImmutable $day): array
{
    return event_occurrences($day, $day);
}

// ---------------------------------------------------------------- připomínky

/**
 * Připomínky, které mají být teď na tabletu vidět (zatím nepotvrzené „Rozumím“).
 * Zobrazují se od času připomenutí do 1 h po začátku (u celodenních do konce dne).
 */
function reminders_due(DateTimeImmutable $now): array
{
    $occurrences = event_occurrences($now->modify('-1 day'), $now->modify('+8 days'));
    $due = [];
    foreach ($occurrences as $occ) {
        if ($occ['remind_minutes'] === null) {
            continue;
        }
        $start = new DateTimeImmutable($occ['start']);
        $base = $occ['all_day'] ? $start->setTime(ALL_DAY_REMIND_HOUR, 0) : $start;
        $remindAt = $base->modify('-' . $occ['remind_minutes'] . ' minutes');
        $expires = $occ['all_day'] ? $start->setTime(23, 59, 59) : $start->modify('+1 hour');
        if ($now >= $remindAt && $now < $expires) {
            $due[] = $occ + ['remind_at' => $remindAt->format('Y-m-d\TH:i')];
        }
    }
    if (!$due) {
        return [];
    }

    // Vyřadit potvrzené
    $result = [];
    foreach ($due as $occ) {
        $row = db_one('SELECT acknowledged_at FROM reminders_sent WHERE event_id = ? AND occurrence_date = ?',
            [$occ['event_id'], $occ['occurrence_date']]);
        if ($row && $row['acknowledged_at'] !== null) {
            continue;
        }
        if (!$row) {
            db_query('INSERT IGNORE INTO reminders_sent (event_id, occurrence_date, shown_at) VALUES (?, ?, ?)',
                [$occ['event_id'], $occ['occurrence_date'], db_datetime($now)]);
        }
        $occ['when_text'] = reminder_when_text($occ, $now);
        $result[] = $occ;
    }
    return $result;
}

/** Lidský popis, kdy událost je: „dnes v 10:30“, „zítra“, „ve středu 3. prosince“… */
function reminder_when_text(array $occ, DateTimeImmutable $now): string
{
    $start = new DateTimeImmutable($occ['start']);
    $days = (int) $now->setTime(0, 0)->diff($start->setTime(0, 0))->format('%r%a');
    $day = match (true) {
        $days === 0 => 'dnes',
        $days === 1 => 'zítra',
        $days === 2 => 'pozítří',
        default     => cz_weekday($start) . ' ' . cz_date($start),
    };
    return $occ['all_day'] ? $day : $day . ' v ' . $start->format('G:i');
}

function reminder_acknowledge(int $eventId, string $occurrenceDate): bool
{
    if (!DateTimeImmutable::createFromFormat('!Y-m-d', $occurrenceDate) || !event_get($eventId)) {
        return false;
    }
    $now = db_datetime(now());
    db_query(
        'INSERT INTO reminders_sent (event_id, occurrence_date, shown_at, acknowledged_at) VALUES (?, ?, ?, ?)
         ON DUPLICATE KEY UPDATE acknowledged_at = VALUES(acknowledged_at)',
        [$eventId, $occurrenceDate, $now, $now]
    );
    return true;
}
