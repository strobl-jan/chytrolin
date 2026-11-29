<?php
/**
 * Klient pro Gemini Interactions API (v1, stabilní).
 * Ověřeno v dokumentaci 11/2026: POST /v1/interactions, hlavička x-goog-api-key,
 * bezstavový režim store=false (historii posíláme sami), function calling přes tools typu "function",
 * zvuk/obrázek inline jako base64 ({type: audio|image, data, mime_type}), limit požadavku 20 MB.
 */
declare(strict_types=1);

final class GeminiException extends RuntimeException
{
    /** @param string $kind limit|timeout|config|error */
    public function __construct(string $message, public readonly string $kind = 'error', int $code = 0)
    {
        parent::__construct($message, $code);
    }
}

function gemini_enabled(): bool
{
    return trim((string) config('GEMINI_API_KEY', '')) !== '';
}

/** Zavolá Interactions API. Vrací dekódovanou odpověď, při chybě GeminiException. */
function gemini_interact(array $body, int $timeout = 40): array
{
    if (!gemini_enabled()) {
        throw new GeminiException('Chybí GEMINI_API_KEY v config.php', 'config');
    }
    $body += ['model' => (string) config('GEMINI_MODEL', 'gemini-3.8-flash'), 'store' => false];
    $json = json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    $ch = curl_init((string) config('GEMINI_API_URL', 'https://generativelanguage.googleapis.com/v1/interactions'));
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_POSTFIELDS     => $json,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 8,
        CURLOPT_TIMEOUT        => $timeout,
        CURLOPT_HTTPHEADER     => [
            'Content-Type: application/json',
            'x-goog-api-key: ' . config('GEMINI_API_KEY'),
        ],
    ]);
    $raw = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $errno = curl_errno($ch);
    $err = curl_error($ch);
    curl_close($ch);

    if ($raw === false) {
        throw new GeminiException('Gemini nedostupné: ' . $err, $errno === CURLE_OPERATION_TIMEDOUT ? 'timeout' : 'error');
    }
    $data = json_decode((string) $raw, true);
    if ($status === 429) {
        throw new GeminiException('Gemini: vyčerpaný limit (429)', 'limit', 429);
    }
    if ($status >= 400 || !is_array($data)) {
        $msg = is_array($data) ? ($data['error']['message'] ?? json_encode($data)) : substr((string) $raw, 0, 300);
        throw new GeminiException("Gemini HTTP $status: $msg", 'error', $status);
    }
    return $data;
}

/** Text ze všech kroků model_output. */
function gemini_output_text(array $resp): string
{
    $out = '';
    foreach ($resp['steps'] ?? [] as $step) {
        if (($step['type'] ?? '') !== 'model_output') {
            continue;
        }
        foreach ($step['content'] ?? [] as $c) {
            if (($c['type'] ?? '') === 'text') {
                $out .= $c['text'];
            }
        }
    }
    return trim($out);
}

/** Kroky function_call: [['id' => …, 'name' => …, 'arguments' => [...]], …] */
function gemini_function_calls(array $resp): array
{
    return array_values(array_filter($resp['steps'] ?? [], static fn ($s) => ($s['type'] ?? '') === 'function_call'));
}

function gemini_usage(array $resp): array
{
    return [
        'in'  => (int) ($resp['usage']['total_input_tokens'] ?? 0),
        'out' => (int) ($resp['usage']['total_output_tokens'] ?? 0),
    ];
}

/** Vytáhne první JSON objekt z odpovědi modelu (může být obalený ```json … ```). */
function gemini_parse_json(string $text): ?array
{
    $text = preg_replace('/^```(?:json)?\s*|\s*```$/m', '', trim($text)) ?? $text;
    $start = strpos($text, '{');
    $end = strrpos($text, '}');
    if ($start === false || $end === false || $end <= $start) {
        return null;
    }
    $data = json_decode(substr($text, $start, $end - $start + 1), true);
    return is_array($data) ? $data : null;
}
