<?php
/** GET ?id=N&size=full|thumb: soubor fotky (spárovaný tablet nebo admin). */
declare(strict_types=1);
require __DIR__ . '/../../src/bootstrap.php';
if (!current_device() && !current_admin()) {
    http_response_code(401);
    exit;
}
$p = db_one('SELECT file FROM photos WHERE id = ? AND file IS NOT NULL', [(int) ($_GET['id'] ?? 0)]);
$path = $p ? photo_path((string) $p['file'], ($_GET['size'] ?? '') === 'thumb' ? 'thumb' : 'full') : null;
if (!$path || !is_file($path)) {
    http_response_code(404);
    exit;
}
header('Content-Type: image/jpeg');
header('Content-Length: ' . filesize($path));
header('Cache-Control: private, max-age=2592000');
readfile($path);
