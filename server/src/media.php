<?php
/**
 * Nápady na jídlo, rádia a videa („mini televize“).
 */
declare(strict_types=1);

/** Rychlé filtry nápadů (štítek => popisek pro tlačítko). */
const IDEA_FILTERS = [
    'kuřecí' => 'Kuřecí', 'vepřové' => 'Vepřové', 'hovězí' => 'Hovězí', 'mleté' => 'Mleté maso',
    'ryba' => 'Ryba', 'bez masa' => 'Bez masa', 'polévka' => 'Polévka', 'těstoviny' => 'Těstoviny',
    'sladké' => 'Sladké', 'rychlé' => 'Do 30 minut', 'levné' => 'Levné', 'víkend' => 'Na víkend',
];

function idea_public(array $r): array
{
    return [
        'id' => (int) $r['id'],
        'title' => $r['title'],
        'note' => $r['note'],
        'minutes' => $r['minutes'] === null ? null : (int) $r['minutes'],
        'tags' => array_values(array_filter(array_map('trim', explode(',', (string) $r['tags'])))),
    ];
}

/** Nápady podle štítku (prázdný = všechny), náhodně zamíchané. */
function ideas_pick(string $tag = '', int $limit = 6): array
{
    $params = [];
    $where = 'active = 1';
    if ($tag !== '') {
        $where .= " AND CONCAT(',', tags, ',') LIKE ?";
        $params[] = '%,' . $tag . ',%';
    }
    $limit = max(1, min(30, $limit));
    return array_map('idea_public', db_all("SELECT * FROM ideas WHERE $where ORDER BY RAND() LIMIT $limit", $params));
}

function radio_stations(): array
{
    return array_map(static fn ($r) => ['id' => (int) $r['id'], 'name' => $r['name'], 'note' => $r['note'], 'url' => $r['url']],
        db_all('SELECT * FROM radio_stations WHERE active = 1 ORDER BY sort, name'));
}

/** Najde stanici podle jména (pro hlasové „pusť Dvojku“). */
function radio_find(string $name): ?array
{
    $q = text_fold($name);
    $best = null;
    $bestScore = 0;
    foreach (radio_stations() as $s) {
        $n = text_fold($s['name']);
        $score = $n === $q ? 100 : (str_contains($q, $n) || str_contains($n, $q) ? 60 : similar_text($n, $q));
        if ($score > $bestScore) {
            [$best, $bestScore] = [$s, $score];
        }
    }
    return $bestScore >= 4 ? $best : null;
}

function video_favorites(): array
{
    return array_map(static fn ($r) => ['id' => (int) $r['id'], 'title' => $r['title'], 'youtube' => $r['youtube']],
        db_all('SELECT * FROM video_favorites ORDER BY sort, title'));
}

/**
 * Vyhledá videa na YouTube přes vlastní SearXNG (engine youtube, bez API klíče).
 * Vrací [['id' => 'abc123XYZ_-', 'title', 'channel', 'thumb', 'length'], …] nebo ['error' => …].
 */
function youtube_search(string $query, int $limit = 8): array
{
    $query = trim(mb_substr($query, 0, 120));
    $base = rtrim((string) config('SEARXNG_URL', ''), '/');
    if ($query === '' || $base === '') {
        return ['error' => 'Hledání videí není nastavené (SearXNG).'];
    }
    $ch = curl_init($base . '/search?' . http_build_query([
        'q' => $query, 'format' => 'json', 'categories' => 'videos', 'engines' => 'youtube', 'language' => 'cs', 'safesearch' => 1,
    ]));
    curl_setopt_array($ch, [CURLOPT_RETURNTRANSFER => true, CURLOPT_CONNECTTIMEOUT => 3, CURLOPT_TIMEOUT => 15]);
    $body = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    curl_close($ch);
    $data = $body ? json_decode((string) $body, true) : null;
    if ($status !== 200 || !is_array($data)) {
        app_log('warning', "YouTube přes SearXNG: HTTP $status");
        return ['error' => 'Hledání videí teď nefunguje.'];
    }
    $out = [];
    foreach ($data['results'] ?? [] as $r) {
        $id = youtube_id((string) ($r['url'] ?? '')) ?? youtube_id((string) ($r['iframe_src'] ?? ''));
        if (!$id || isset($out[$id])) {
            continue;
        }
        $out[$id] = [
            'id' => $id,
            'title' => mb_substr(trim((string) ($r['title'] ?? '')), 0, 150),
            'channel' => mb_substr(trim((string) ($r['author'] ?? '')), 0, 80),
            'length' => is_string($r['length'] ?? null) ? $r['length'] : null,
            'thumb' => "https://i.ytimg.com/vi/$id/mqdefault.jpg",
        ];
        if (count($out) >= $limit) {
            break;
        }
    }
    return array_values($out);
}

/** ID videa z odkazu YouTube (watch?v=, youtu.be/, embed/), nebo null. */
function youtube_id(string $url): ?string
{
    if (preg_match('~(?:v=|youtu\.be/|/embed/|/shorts/)([A-Za-z0-9_-]{11})~', $url, $m)) {
        return $m[1];
    }
    return null;
}

/** Kde máma skončila u videa z YouTube (0 = od začátku). */
function youtube_position(string $id): int
{
    $row = db_one('SELECT position_s FROM youtube_positions WHERE youtube_id = ?', [$id]);
    return $row ? (int) $row['position_s'] : 0;
}

function youtube_save_position(string $id, string $title, int $position, ?int $duration, bool $ended): void
{
    if (!preg_match('/^[A-Za-z0-9_-]{6,20}$/', $id)) {
        return;
    }
    // Dokoukané (nebo skoro) → příště od začátku
    if ($ended || ($duration && $position > $duration - 30)) {
        $position = 0;
    }
    db_query('INSERT INTO youtube_positions (youtube_id, title, position_s, duration_s, updated_at) VALUES (?, ?, ?, ?, ?)
              ON DUPLICATE KEY UPDATE title = VALUES(title), position_s = VALUES(position_s),
                                      duration_s = COALESCE(VALUES(duration_s), duration_s), updated_at = VALUES(updated_at)',
        [$id, mb_substr($title, 0, 200), max(0, $position), $duration ?: null, db_datetime(now())]);
}

/** Rozkoukaná videa z YouTube (posledních 30 dní), nejnovější první. */
function youtube_in_progress(int $limit = 8): array
{
    $rows = db_all('SELECT * FROM youtube_positions WHERE position_s > 10 AND updated_at > ? ORDER BY updated_at DESC LIMIT ' . (int) $limit,
        [db_datetime(now()->modify('-30 days'))]);
    return array_map(static fn ($r) => ['id' => $r['youtube_id'], 'title' => $r['title'], 'position' => (int) $r['position_s'],
        'duration' => $r['duration_s'] === null ? null : (int) $r['duration_s']], $rows);
}
