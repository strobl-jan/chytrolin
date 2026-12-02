<?php
/** POST {text}: přirozený hlas (WAV) přes Gemini TTS. Při chybě 503 – tablet pak použije hlas Androidu. */
declare(strict_types=1);
require __DIR__ . '/../../src/bootstrap.php';
api_boot();
require_device();
require_app_header();
$text = (string) (json_input()['text'] ?? '');
try {
    $wav = tts_wav($text);
} catch (GeminiException $e) {
    app_log('info', 'TTS nedostupné: ' . $e->getMessage());
    json_error('Hlas teď není dostupný.', 503);
}
header_remove('Content-Type');
header('Content-Type: audio/wav');
header('Content-Length: ' . strlen($wav));
header('Cache-Control: no-store');
echo $wav;
