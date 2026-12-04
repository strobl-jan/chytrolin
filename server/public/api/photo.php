<?php
/**
 * GET ?id=N&size=full|thumb: přesměrování na zmenšenou fotku přímo na OneDrivu (spárovaný tablet nebo admin).
 * Server obrázek nestahuje ani neukládá; odkaz od Microsoftu platí jen pár minut.
 */
declare(strict_types=1);
require __DIR__ . '/../../src/bootstrap.php';
if (!current_device() && !current_admin()) {
    http_response_code(401);
    exit;
}
if (session_status() === PHP_SESSION_ACTIVE) {
    session_write_close();
}
$p = db_one('SELECT id, source_id FROM photos WHERE id = ?', [(int) ($_GET['id'] ?? 0)]);
try {
    $url = $p ? photo_image_url($p, ($_GET['size'] ?? '') === 'thumb' ? 'thumb' : 'full') : null;
} catch (Throwable $e) {
    app_log('warning', 'Fotka z OneDrivu: ' . $e->getMessage());
    http_response_code(502);
    exit;
}
if (!$url) {
    http_response_code(404);
    exit;
}
header('Cache-Control: private, max-age=180');
header('Location: ' . $url, true, 302);
