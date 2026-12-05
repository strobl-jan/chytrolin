<?php
/**
 * GET ?id=N: nahrávka hlasové zprávy (tablet, admin, nebo člen rodiny se zprávami).
 * Umí HTTP Range – Safari na iPhonu bez něj zvuk nepřehraje.
 */
declare(strict_types=1);
require __DIR__ . '/../../src/bootstrap.php';
$family = current_family();
if (!current_device() && !current_admin() && !($family && $family['can_messages'])) {
    http_response_code(401);
    exit;
}
if (session_status() === PHP_SESSION_ACTIVE) {
    session_write_close();
}
$m = db_one("SELECT file, mime, user_id FROM messages WHERE id = ? AND kind = 'voice'", [(int) ($_GET['id'] ?? 0)]);
// Člen rodiny slyší jen svoje zprávy a odpovědi mámy jemu
if ($m && !current_device() && !current_admin() && (int) $m['user_id'] !== (int) $family['id']) {
    $m = null;
}
$path = $m ? message_dir() . '/' . basename((string) $m['file']) : null;
if (!$path || !is_file($path)) {
    http_response_code(404);
    exit;
}
$size = (int) filesize($path);
$start = 0;
$end = $size - 1;
header('Content-Type: ' . ($m['mime'] ?: 'application/octet-stream'));
header('Accept-Ranges: bytes');
header('Cache-Control: private, max-age=86400');
header('X-Content-Type-Options: nosniff');
if (preg_match('/^bytes=(\d*)-(\d*)$/', (string) ($_SERVER['HTTP_RANGE'] ?? ''), $r) && ($r[1] !== '' || $r[2] !== '')) {
    if ($r[1] === '') {
        $start = max(0, $size - (int) $r[2]);
    } else {
        $start = (int) $r[1];
        if ($r[2] !== '') {
            $end = min($end, (int) $r[2]);
        }
    }
    if ($start > $end) {
        http_response_code(416);
        header("Content-Range: bytes */$size");
        exit;
    }
    http_response_code(206);
    header("Content-Range: bytes $start-$end/$size");
}
header('Content-Length: ' . ($end - $start + 1));
if (request_method() === 'HEAD') {
    exit;
}
$fp = fopen($path, 'rb');
fseek($fp, $start);
echo fread($fp, $end - $start + 1);
