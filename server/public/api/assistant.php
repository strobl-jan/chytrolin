<?php
/**
 * POST multipart: audio (WebM/Ogg, max 10 MB), mode = query|dictation, screen = aktuální obrazovka.
 * Zvuk sem tablet pošle až po detekci oslovení (nebo po stisku „Mluvit“).
 * Odpověď: {heard, reply, actions: [{type: open, route} | {type: confirm, token, summary, preview?}], status}
 */
declare(strict_types=1);
require __DIR__ . '/../../src/bootstrap.php';
api_boot();
$device = require_device();
if (request_method() !== 'POST') {
    json_error('Použijte POST.', 405);
}
require_app_header();

$file = $_FILES['audio'] ?? null;
if (!$file || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK || $file['size'] < 1000) {
    json_error('Nahrávka chybí nebo je prázdná.');
}
if ($file['size'] > 10 * 1024 * 1024) {
    json_error('Nahrávka je příliš dlouhá.');
}
$mime = (string) ($_POST['mime'] ?? 'audio/webm');
$mime = preg_replace('/;.*$/', '', $mime);
if (!in_array($mime, ['audio/webm', 'audio/ogg', 'audio/wav', 'audio/mp4', 'audio/aac'], true)) {
    $mime = 'audio/webm';
}
$audio = (string) file_get_contents($file['tmp_name']);
$mode = ($_POST['mode'] ?? 'query') === 'dictation' ? 'dictation' : 'query';
$screen = preg_replace('/[^a-z\-\/0-9]/', '', (string) ($_POST['screen'] ?? 'home'));

set_time_limit(120);
$GLOBALS['ASSISTANT_LAST_LOG_ID'] = 0;
$result = $mode === 'dictation'
    ? assistant_handle_dictation($device, $audio, $mime)
    : assistant_handle_audio($device, $audio, $mime, $screen);
try {
    voice_debug_attach((int) $GLOBALS['ASSISTANT_LAST_LOG_ID'], [
        'source' => $_POST['source'] ?? null, 'wake_text' => $_POST['wake_text'] ?? null,
        'end_reason' => $_POST['end_reason'] ?? null, 'rec_ms' => $_POST['rec_ms'] ?? null,
        'speech_ms' => $_POST['speech_ms'] ?? null, 'levels' => $_POST['levels'] ?? null,
    ], $audio, $mime);
} catch (Throwable $e) {
    app_log('warning', 'Ladění poslechu: ' . $e->getMessage());
}
json_out($result);
