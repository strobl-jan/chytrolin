<?php
/**
 * Hledání na internetu přes vlastní SearXNG (Docker, jen na 127.0.0.1).
 * Ověřeno v dokumentaci: GET /search?q=…&format=json; formát json musí být povolený v settings.yml (search.formats).
 */
declare(strict_types=1);

function search_web(string $query): array
{
    $query = trim(mb_substr($query, 0, 200));
    $base = rtrim((string) config('SEARXNG_URL', ''), '/');
    if ($query === '' || $base === '') {
        return ['error' => 'Hledání není nastavené'];
    }
    $ch = curl_init($base . '/search?' . http_build_query(['q' => $query, 'format' => 'json', 'language' => 'cs', 'safesearch' => 1]));
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 3,
        CURLOPT_TIMEOUT        => 12,
        CURLOPT_HTTPHEADER     => ['Accept: application/json'],
    ]);
    $body = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    curl_close($ch);
    $data = $body ? json_decode((string) $body, true) : null;
    if ($status !== 200 || !is_array($data)) {
        app_log('warning', "SearXNG HTTP $status");
        return ['error' => 'Hledání teď nefunguje'];
    }
    $results = [];
    foreach (array_slice($data['results'] ?? [], 0, 5) as $r) {
        $results[] = [
            'title'   => mb_substr((string) ($r['title'] ?? ''), 0, 200),
            'snippet' => mb_substr(trim((string) ($r['content'] ?? '')), 0, 500),
            'source'  => parse_url((string) ($r['url'] ?? ''), PHP_URL_HOST) ?: '',
        ];
    }
    if (!empty($data['answers'])) {
        array_unshift($results, ['title' => 'Přímá odpověď', 'snippet' => mb_substr(implode(' ', array_map(
            static fn ($a) => is_array($a) ? (string) ($a['answer'] ?? '') : (string) $a, $data['answers'])), 0, 500), 'source' => '']);
    }
    return ['query' => $query, 'results' => $results];
}
