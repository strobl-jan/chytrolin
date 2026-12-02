<?php
/** GET ?f=<soubor> | ?basemap=light|dark: obrázek radaru nebo podkladové mapy z cache. */
declare(strict_types=1);
require __DIR__ . '/../../src/bootstrap.php';
if (!current_device() && !current_admin()) {
    http_response_code(401);
    exit;
}
if (isset($_GET['basemap'])) {
    $path = radar_basemap((string) $_GET['basemap']);
    $maxAge = 30 * 86400;
} else {
    $f = (string) ($_GET['f'] ?? '');
    // jen naše názvy souborů, žádné ../
    $ok = preg_match('#^pacz2gmaps3\.[A-Za-z0-9._]+\.png$#', $f) && !str_contains($f, '..');
    $path = $ok ? radar_dir() . '/' . $f : null;
    $maxAge = 3 * 3600;
}
if (!$path || !is_file($path)) {
    http_response_code(404);
    exit;
}
header('Content-Type: image/png');
header('Content-Length: ' . filesize($path));
header("Cache-Control: private, max-age=$maxAge");
readfile($path);
