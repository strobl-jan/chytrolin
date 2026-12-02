<?php
/**
 * Přirozený hlas: Gemini TTS (ověřeno 12/2026 v dokumentaci „Speech generation“):
 *  POST …/v1beta/interactions, model gemini-3.8-flash-tts (free tier, čeština podporovaná),
 *  input = user_input s textem (+ annotations speech_metadata.style), response_format {type: audio},
 *  generation_config.speech_config = [{voice}]. Odpověď: model_output → content type audio, data = base64 WAV (24 kHz).
 * Výsledky se cachují podle textu – opakované věty (připomínky, pozdravy) se negenerují znovu.
 * Když TTS nejde (limit, výpadek), tablet použije hlas Androidu.
 */
declare(strict_types=1);

const TTS_MAX_CHARS = 900;
const TTS_CACHE_DAYS = 14;

function tts_url(): string
{
    $url = (string) config('GEMINI_TTS_URL', '');
    if ($url !== '') {
        return $url;
    }
    return str_replace('/v1/', '/v1beta/', (string) config('GEMINI_API_URL', 'https://generativelanguage.googleapis.com/v1/interactions'));
}

/** Vrací WAV bajty, nebo vyhodí GeminiException. */
/** Je přirozený hlas zapnutý? (GEMINI_TTS_MODEL = '' ho vypne, tablet pak mluví hlasem Androidu) */
function tts_enabled(): bool
{
    return gemini_enabled() && (string) config('GEMINI_TTS_MODEL', 'gemini-3.8-flash-tts') !== '';
}

function tts_wav(string $text): string
{
    $text = trim(mb_substr(preg_replace('/\s+/u', ' ', $text) ?? '', 0, TTS_MAX_CHARS));
    if ($text === '') {
        throw new GeminiException('Prázdný text', 'error');
    }
    $voice = (string) config('GEMINI_TTS_VOICE', 'Puck');
    $model = (string) config('GEMINI_TTS_MODEL', 'gemini-3.8-flash-tts');
    $style = (string) config('GEMINI_TTS_STYLE', 'přátelsky, klidně a přirozeně, jako dobrý kamarád; česky');
    $key = sha1("$model|$voice|$style|$text");
    $file = storage_path('cache/tts/' . $key . '.wav');
    if (is_file($file)) {
        @touch($file);
        return (string) file_get_contents($file);
    }
    if (!gemini_enabled()) {
        throw new GeminiException('Chybí GEMINI_API_KEY', 'config');
    }
    $resp = gemini_request([
        'model' => $model,
        'store' => false,
        'input' => [['type' => 'user_input', 'content' => [[
            'type' => 'text',
            'text' => $text,
            'annotations' => [['type' => 'speech_metadata', 'style' => $style]],
        ]]]],
        'response_format' => ['type' => 'audio'],
        'generation_config' => ['speech_config' => [['voice' => $voice]]],
    ], 30, tts_url());
    $audio = null;
    foreach ($resp['steps'] ?? [] as $step) {
        foreach ($step['content'] ?? [] as $c) {
            if (($c['type'] ?? '') === 'audio' && !empty($c['data'])) {
                $audio = base64_decode((string) $c['data'], true);
            }
        }
    }
    if (!$audio) {
        throw new GeminiException('TTS nevrátil zvuk', 'error');
    }
    if (strncmp($audio, 'RIFF', 4) !== 0) {
        $audio = tts_wrap_pcm($audio); // kdyby přišlo surové PCM 24 kHz / 16 bit / mono
    }
    @mkdir(dirname($file), 0775, true);
    file_put_contents($file, $audio);
    if (random_int(1, 30) === 1) {
        foreach (glob(storage_path('cache/tts') . '/*.wav') ?: [] as $old) {
            if (filemtime($old) < time() - TTS_CACHE_DAYS * 86400) {
                @unlink($old);
            }
        }
    }
    return $audio;
}

/** Obalí surové PCM (24 kHz, 16 bit, mono) hlavičkou WAV. */
function tts_wrap_pcm(string $pcm, int $rate = 24000): string
{
    $len = strlen($pcm);
    return 'RIFF' . pack('V', 36 + $len) . 'WAVE' . 'fmt ' . pack('VvvVVvv', 16, 1, 1, $rate, $rate * 2, 2, 16)
        . 'data' . pack('V', $len) . $pcm;
}
