<?php
/** GET ?date=YYYY-MM-DD: jmeniny a státní svátek pro daný den (výchozí dnes). */
declare(strict_types=1);
require __DIR__ . '/../../src/bootstrap.php';
api_boot();
require_device();

$date = isset($_GET['date']) ? DateTimeImmutable::createFromFormat('!Y-m-d', (string) $_GET['date']) : now()->setTime(0, 0);
if (!$date) {
    json_error('Neplatné datum.');
}
json_out(day_info($date));
