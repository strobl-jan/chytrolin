<?php
/**
 * Cron: předem stáhne počasí, aby tablet nikdy nečekal na Open-Meteo.
 * Doporučeno každých 15 minut, v crontabu: 0,15,30,45 * * * * php /cesta/server/cron/weather.php
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit;
}
require __DIR__ . '/../src/bootstrap.php';

$w = weather_get(true);
if (!$w || $w['stale']) {
    fwrite(STDERR, "Počasí se nepodařilo stáhnout (podrobnosti ve storage/logs).\n");
    exit(1);
}
echo 'Počasí OK: ' . $w['current']['temp'] . " °C\n";
