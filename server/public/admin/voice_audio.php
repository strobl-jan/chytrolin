<?php
/** Admin: přehrání uložené nahrávky dotazu (jen při zapnutém ladění poslechu, mažou se po 3 dnech). */
declare(strict_types=1);
require __DIR__ . '/../../src/bootstrap.php';
require_admin();
$row = db_one('SELECT audio_file FROM assistant_log WHERE id = ?', [(int) ($_GET['id'] ?? 0)]);
$file = $row['audio_file'] ?? '';
$path = voice_debug_dir() . '/' . basename((string) $file);
if ($file === '' || !preg_match('/^\d+-[a-f0-9]{12}\.(webm|ogg|m4a)$/', $file) || !is_file($path)) {
    http_response_code(404);
    exit('Nahrávka už není k dispozici.');
}
$types = ['webm' => 'audio/webm', 'ogg' => 'audio/ogg', 'm4a' => 'audio/mp4'];
header('Content-Type: ' . $types[pathinfo($file, PATHINFO_EXTENSION)]);
header('Content-Length: ' . filesize($path));
header('Cache-Control: private, no-store');
header('X-Content-Type-Options: nosniff');
readfile($path);
