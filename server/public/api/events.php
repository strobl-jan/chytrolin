<?php
/**
 * GET  ?from=YYYY-MM-DD&to=YYYY-MM-DD  výskyty událostí (max. 62 dní) + svátky v rozsahu
 * POST {title, start_date, all_day, start_time, remind_minutes, …}  nová událost z tabletu
 */
declare(strict_types=1);
require __DIR__ . '/../../src/bootstrap.php';
api_boot();
require_device();

if (request_method() === 'POST') {
    require_app_header();
    [$data, $errors] = event_validate(json_input());
    if ($errors) {
        json_out(['error' => reset($errors), 'fields' => $errors], 422);
    }
    $id = event_create($data, 'tablet');
    json_out(['ok' => true, 'id' => $id], 201);
}

$from = DateTimeImmutable::createFromFormat('!Y-m-d', (string) ($_GET['from'] ?? ''));
$to = DateTimeImmutable::createFromFormat('!Y-m-d', (string) ($_GET['to'] ?? ''));
if (!$from || !$to || $to < $from || $from->diff($to)->days > 62) {
    json_error('Neplatný rozsah dat.');
}

$holidays = [];
for ($y = (int) $from->format('Y'); $y <= (int) $to->format('Y'); $y++) {
    foreach (cz_holidays($y) as $date => $name) {
        if ($date >= $from->format('Y-m-d') && $date <= $to->format('Y-m-d')) {
            $holidays[$date] = $name;
        }
    }
}

json_out([
    'from'        => $from->format('Y-m-d'),
    'to'          => $to->format('Y-m-d'),
    'occurrences' => event_occurrences($from, $to),
    'holidays'    => (object) $holidays,
]);
