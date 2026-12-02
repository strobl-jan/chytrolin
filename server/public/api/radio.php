<?php
/** GET: seznam rádií (jen HTTPS streamy). */
declare(strict_types=1);
require __DIR__ . '/../../src/bootstrap.php';
api_boot();
require_device();
json_out(['stations' => radio_stations()]);
