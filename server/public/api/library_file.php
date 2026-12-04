<?php
/**
 * GET ?id=N: přesměrování na video přímo na OneDrivu (dočasný odkaz, podporuje přetáčení – HTTP Range).
 * ?id=N&thumb=1: přesměrování na náhled. Jen pro spárovaný tablet nebo admina; server video neukládá ani nepřeposílá.
 * Odkaz od Microsoftu může po čase vypršet – přehrávač si pak řekne o nový (modules/videos.js).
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
$row = db_one("SELECT play_path FROM library_videos WHERE id = ? AND status = 'ready'", [(int) ($_GET['id'] ?? 0)]);
$thumb = isset($_GET['thumb']);
try {
    $url = $row ? ($thumb ? library_thumb_url($row) : library_play_url($row)) : null;
} catch (Throwable $e) {
    app_log('warning', 'Video z OneDrivu: ' . $e->getMessage());
    http_response_code(502);
    exit;
}
if (!$url) {
    http_response_code(404);
    exit;
}
header($thumb ? 'Cache-Control: private, max-age=180' : 'Cache-Control: no-store');
header('Location: ' . $url, true, 302);
