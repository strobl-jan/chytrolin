<?php
/** GET: počasí – teď, 24 hodin a 7 dní. */
declare(strict_types=1);
require __DIR__ . '/../../src/bootstrap.php';
api_boot();
require_device();

$weather = weather_get();
if (!$weather) {
    json_error('Počasí se teď nepodařilo načíst.', 503);
}
json_out($weather);
