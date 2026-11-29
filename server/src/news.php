<?php
/**
 * Zprávy z RSS. URL ověřeny 11/2026:
 *   ČT24:     https://ct24.ceskatelevize.cz/rss            (všechny zprávy, ~30 položek)
 *   iROZHLAS: https://www.irozhlas.cz/rss/irozhlas         (~20 položek)
 * Cache 15 minut, při výpadku poslední uložená data. Tablet nikam nenaviguje – odkazy se nepoužívají.
 */
declare(strict_types=1);

const NEWS_FEEDS = [
    'ČT24'     => 'https://ct24.ceskatelevize.cz/rss',
    'iROZHLAS' => 'https://www.irozhlas.cz/rss/irozhlas',
];
const NEWS_TTL = 15 * 60;
const NEWS_MAX = 24;

function news_clean(string $html): string
{
    $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    $text = str_replace("\u{00A0}", ' ', $text);
    return trim((string) preg_replace('/\s+/u', ' ', $text));
}

/** Stáhne a rozparsuje jeden feed. Při chybě výjimka. */
function news_fetch_feed(string $source, string $url): array
{
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_MAXREDIRS      => 3,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_TIMEOUT        => 12,
        CURLOPT_USERAGENT      => 'Chytrolin/1.0 (domaci tablet)',
    ]);
    $body = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    curl_close($ch);
    if ($body === false || $status !== 200) {
        throw new RuntimeException("$source: HTTP $status");
    }
    $prev = libxml_use_internal_errors(true);
    $xml = simplexml_load_string((string) $body, 'SimpleXMLElement', LIBXML_NOCDATA | LIBXML_NONET);
    libxml_use_internal_errors($prev);
    if (!$xml || !isset($xml->channel->item)) {
        throw new RuntimeException("$source: neplatné RSS");
    }
    $items = [];
    foreach ($xml->channel->item as $it) {
        $title = news_clean((string) $it->title);
        if ($title === '') {
            continue;
        }
        $ts = strtotime((string) $it->pubDate) ?: time();
        $perex = news_clean((string) $it->description);
        if (mb_strlen($perex) > 400) {
            $perex = mb_substr($perex, 0, 397) . '…';
        }
        $items[] = [
            'id'        => substr(md5($source . $title), 0, 12),
            'source'    => $source,
            'title'     => $title,
            'perex'     => $perex,
            'category'  => news_clean((string) ($it->category ?? '')),
            'published' => date('c', $ts),
            'time_text' => date('Y-m-d', $ts) === date('Y-m-d') ? date('G:i', $ts) : cz_date(new DateTimeImmutable('@' . $ts)) . ' ' . date('G:i', $ts),
            'ts'        => $ts,
        ];
    }
    return $items;
}

/** Zprávy z cache, nebo čerstvě stažené. ['items' => [...], 'fetched_at', 'stale'] */
function news_get(bool $force = false): array
{
    $file = storage_path('cache/news.json');
    $cache = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;
    $age = $cache ? time() - (int) $cache['fetched_at'] : PHP_INT_MAX;
    if (!$force && $cache && ($age < NEWS_TTL || time() - (int) ($cache['error_at'] ?? 0) < 300)) {
        return $cache + ['stale' => $age >= NEWS_TTL];
    }
    $all = [];
    $errors = [];
    foreach (NEWS_FEEDS as $source => $url) {
        try {
            $all = array_merge($all, news_fetch_feed($source, $url));
        } catch (Throwable $e) {
            $errors[] = $e->getMessage();
            app_log('warning', 'Zprávy: ' . $e->getMessage());
            // Zdroj, který teď nejde, doplníme z cache
            foreach ($cache['items'] ?? [] as $old) {
                if ($old['source'] === $source) {
                    $all[] = $old;
                }
            }
        }
    }
    if (!$all) {
        if ($cache) {
            $cache['error_at'] = time();
            file_put_contents($file, json_encode($cache, JSON_UNESCAPED_UNICODE), LOCK_EX);
            return $cache + ['stale' => true];
        }
        return ['items' => [], 'fetched_at' => time(), 'stale' => true];
    }
    usort($all, static fn ($a, $b) => $b['ts'] <=> $a['ts']);
    $seen = [];
    $items = [];
    foreach ($all as $it) {
        $key = mb_strtolower(mb_substr($it['title'], 0, 60));
        if (isset($seen[$key])) {
            continue;
        }
        $seen[$key] = true;
        $items[] = $it;
        if (count($items) >= NEWS_MAX) {
            break;
        }
    }
    $data = ['items' => $items, 'fetched_at' => time()];
    file_put_contents($file, json_encode($data, JSON_UNESCAPED_UNICODE), LOCK_EX);
    return $data + ['stale' => (bool) $errors];
}
