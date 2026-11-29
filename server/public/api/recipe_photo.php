<?php
/** GET ?id=N&size=thumb|full: fotka receptu (pro spárovaný tablet nebo přihlášeného admina). */
declare(strict_types=1);
require __DIR__ . '/../../src/bootstrap.php';

if (!current_device() && !current_admin()) {
    http_response_code(401);
    exit;
}
$r = db_one('SELECT photo FROM recipes WHERE id = ?', [(int) ($_GET['id'] ?? 0)]);
$size = ($_GET['size'] ?? '') === 'thumb' ? 'thumb' : 'full';
$path = $r && $r['photo'] ? recipe_photo_path((string) $r['photo'], $size) : null;
if (!$path || !is_file($path)) {
    http_response_code(404);
    exit;
}
header('Content-Type: image/jpeg');
header('Content-Length: ' . filesize($path));
header('Cache-Control: private, max-age=2592000'); // URL obsahuje verzi fotky
readfile($path);
