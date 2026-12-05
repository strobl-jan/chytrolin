<?php
/**
 * Rodinná appka – fotky do galerie mámy.
 * GET                                 posledních 60 fotek (náhledy přes /api/photo.php)
 * POST multipart: photo (soubor)      nahraje fotku na OneDrive do Fotky/<jméno>/ a hned ji zařadí
 * POST JSON {action: delete, id}      smaže fotku, kterou jsem nahrál já (i z OneDrivu)
 * Na serveru fotka zůstane jen chvilku, než ji rclone pošle na OneDrive.
 */
declare(strict_types=1);
require __DIR__ . '/../../src/bootstrap.php';
api_boot();
$user = require_family('can_photos');
$remote = photos_remote();
if ($remote === '') {
    json_error('Galerie fotek zatím není nastavená.', 503);
}

const UPLOAD_TYPES = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/heic' => 'heic', 'image/heif' => 'heif', 'image/webp' => 'webp'];
const UPLOAD_MAX = 30 * 1024 * 1024;

if (request_method() === 'POST' && isset($_FILES['photo'])) {
    $f = $_FILES['photo'];
    if (($f['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || !is_uploaded_file($f['tmp_name'])) {
        json_error(in_array($f['error'] ?? 0, [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)
            ? 'Fotka je na server moc velká.' : 'Fotka nedorazila celá, zkus to znovu.', 422);
    }
    $mime = (string) (new finfo(FILEINFO_MIME_TYPE))->file($f['tmp_name']);
    $ext = UPLOAD_TYPES[$mime] ?? null;
    if (!$ext || $f['size'] > UPLOAD_MAX) {
        json_error($ext ? 'Fotka je moc velká.' : 'Tohle není fotka (JPEG, PNG, HEIC).', 422);
    }
    $folder = family_folder_name($user['name']);
    $name = now()->format('Y-m-d H.i.s') . ' ' . bin2hex(random_bytes(2)) . '.' . $ext;
    $rel = $folder . '/' . $name;
    $tmp = storage_path('library/tmp') . '/upload-' . bin2hex(random_bytes(8)) . '.' . $ext;
    try {
        if (!move_uploaded_file($f['tmp_name'], $tmp)) {
            throw new RuntimeException('Fotku se nepodařilo převzít.');
        }
        [$code, $out] = rclone_exec(rclone_cmd('copyto --retries 2 ' . escapeshellarg($tmp) . ' ' . escapeshellarg(rclone_join($remote, $rel))));
        if ($code !== 0) {
            app_log('warning', 'Nahrání fotky na OneDrive: ' . mb_substr($out, -300));
            json_error('Fotku se nepodařilo poslat na OneDrive. Zkus to prosím za chvíli.', 502);
        }
    } finally {
        @unlink($tmp);
    }
    $now = db_datetime(now());
    db_query('INSERT INTO photos (source_id, source_rev, name, uploader, uploaded_by, added_at, synced_at) VALUES (?, ?, ?, ?, ?, ?, ?)',
        [$rel, 'upload', $name, $folder, $user['id'], $now, $now]);
    json_out(['ok' => true, 'id' => (int) db()->lastInsertId()], 201);
}

if (request_method() === 'POST') {
    $in = json_input();
    if (($in['action'] ?? '') !== 'delete') {
        json_error('Neznámá akce.');
    }
    $p = db_one('SELECT id, source_id FROM photos WHERE id = ? AND uploaded_by = ?', [(int) ($in['id'] ?? 0), $user['id']]);
    if (!$p) {
        json_error('Smazat jde jen fotka, kterou jsi nahrál ty.', 403);
    }
    [$code, $out] = rclone_exec(rclone_cmd('deletefile ' . escapeshellarg(rclone_join($remote, (string) $p['source_id']))));
    if ($code !== 0 && !str_contains($out, 'not found') && !str_contains($out, "doesn't exist")) {
        app_log('warning', 'Smazání fotky na OneDrivu: ' . mb_substr($out, -300));
        json_error('Fotku se nepodařilo smazat na OneDrivu.', 502);
    }
    db_query('DELETE FROM photos WHERE id = ?', [$p['id']]);
    json_out(['ok' => true]);
}

$rows = db_all('SELECT id, source_rev, uploader, uploaded_by, added_at, hidden, liked_at FROM photos ORDER BY added_at DESC, id DESC LIMIT 60');
json_out(['photos' => array_map(static fn ($r) => [
    'id' => (int) $r['id'],
    'thumb' => '/api/photo.php?id=' . $r['id'] . '&size=thumb&v=' . substr(md5((string) $r['source_rev']), 0, 8),
    'from' => $r['uploader'],
    'mine' => (int) $r['uploaded_by'] === (int) $user['id'],
    'hidden' => (bool) $r['hidden'],
    'liked' => $r['liked_at'] !== null,
    'when' => message_when_text(new DateTimeImmutable($r['added_at'])),
], $rows)]);
