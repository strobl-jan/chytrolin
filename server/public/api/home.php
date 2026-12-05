<?php
/** GET: souhrn pro domovskou obrazovku (svátky, počasí teď + 3 dny, události dnes a zítra). */
declare(strict_types=1);
require __DIR__ . '/../../src/bootstrap.php';
api_boot();
require_device();

$today = now()->setTime(0, 0);
$tomorrow = $today->modify('+1 day');

$weather = weather_get();
if ($weather) {
    $weather = [
        'city'       => $weather['city'],
        'stale'      => $weather['stale'],
        'fetched_at' => $weather['fetched_at'],
        'current'    => $weather['current'],
        'daily'      => array_slice($weather['daily'], 0, 3),
    ];
}

json_out([
    'now'      => now()->format('c'),
    'today'    => day_info($today),
    'tomorrow' => day_info($tomorrow),
    'weather'  => $weather,
    'fact'     => fact_of_day(),
    'events'   => [
        'today'    => events_on($today),
        'tomorrow' => events_on($tomorrow),
    ],
]);
