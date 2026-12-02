<?php
/** GET: vlastní obrázek pozadí nahraný v adminu (jinak 404 → použije se výchozí). */
declare(strict_types=1);
require __DIR__ . '/../../src/bootstrap.php';
if (!current_device() && !current_admin()) {
    http_response_code(401);
    exit;
}
$path = storage_path('backgrounds/background.jpg');
if (!is_file($path)) {
    http_response_code(404);
    exit;
}
header('Content-Type: image/jpeg');
header('Content-Length: ' . filesize($path));
header('Cache-Control: private, max-age=86400');
readfile($path);
