<?php
/** GET: konfigurace pro tablet (jméno asistenta, oslovení, práh…) – nic tajného. */
declare(strict_types=1);
require __DIR__ . '/../../src/bootstrap.php';
api_boot();
require_device();
json_out(client_config());
