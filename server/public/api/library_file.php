<?php
/**
 * GET ?id=N: soubor videa (MP4) po kouscích přes HTTP Range.  ?id=N&thumb=1: náhled (JPEG).
 * Jen pro spárovaný tablet nebo admina. Na jeden požadavek se pošle nejvýš 8 MB – prohlížeč si
 * řekne o další kus sám, takže PHP proces nikdy neběží celou dobu přehrávání.
 */
declare(strict_types=1);
require __DIR__ . '/../../src/bootstrap.php';
if (!current_device() && !current_admin()) {
    http_response_code(401);
    exit;
}
if (session_status() === PHP_SESSION_ACTIVE) {
    session_write_close(); // nezamykat admin session po dobu přenosu
}
$row = db_one("SELECT file FROM library_videos WHERE id = ? AND status = 'ready'", [(int) ($_GET['id'] ?? 0)]);
$thumb = isset($_GET['thumb']);
$path = $row ? library_file_path($row, $thumb) : null;
if (!$path || !is_file($path)) {
    http_response_code(404);
    exit;
}
$size = (int) filesize($path);
header('Cache-Control: private, max-age=86400');
header('X-Content-Type-Options: nosniff');
if ($thumb) {
    header('Content-Type: image/jpeg');
    header('Content-Length: ' . $size);
    readfile($path);
    exit;
}

const CHUNK_MAX = 8 * 1024 * 1024;
header('Content-Type: video/mp4');
header('Accept-Ranges: bytes');
$start = 0;
$end = $size - 1;
$partial = false;
if (preg_match('/^bytes=(\d*)-(\d*)$/', (string) ($_SERVER['HTTP_RANGE'] ?? ''), $m) && ($m[1] !== '' || $m[2] !== '')) {
    $partial = true;
    if ($m[1] === '') {                 // bytes=-N (posledních N bajtů)
        $start = max(0, $size - (int) $m[2]);
    } else {
        $start = (int) $m[1];
        if ($m[2] !== '') {
            $end = min($end, (int) $m[2]);
        }
    }
    if ($start > $end || $start >= $size) {
        http_response_code(416);
        header("Content-Range: bytes */$size");
        exit;
    }
    $end = min($end, $start + CHUNK_MAX - 1);
} elseif ($size > CHUNK_MAX) {
    // Bez Range rovnou první kus jako 206 – přehrávač si zbytek dovyžádá
    $partial = true;
    $end = CHUNK_MAX - 1;
}
if ($partial) {
    http_response_code(206);
    header("Content-Range: bytes $start-$end/$size");
}
header('Content-Length: ' . ($end - $start + 1));
if (request_method() === 'HEAD') {
    exit;
}
set_time_limit(120);
$fp = fopen($path, 'rb');
fseek($fp, $start);
$left = $end - $start + 1;
while ($left > 0 && !connection_aborted()) {
    $buf = fread($fp, min(256 * 1024, $left));
    if ($buf === false || $buf === '') {
        break;
    }
    echo $buf;
    $left -= strlen($buf);
    flush();
}
fclose($fp);
