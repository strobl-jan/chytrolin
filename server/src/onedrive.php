<?php
/**
 * OneDrive přes Microsoft Graph – jen to, co rclone neumí: dočasné odkazy ke stažení a náhledy.
 * Tablet dostane přesměrování přímo na Microsoft, server soubory neukládá.
 *
 * Přihlášení bere ze souboru rclone (RCLONE_CONFIG, sekce podle názvu remote): token + drive_id.
 * Prošlý token obnoví rclone sám (stačí jakýkoli jeho příkaz) a zapíše do souboru.
 *
 * Ověřeno v dokumentaci Microsoft Graph v1.0 (12/2026):
 *  - GET /drives/{drive-id}/root:/{cesta}?select=id,@microsoft.graph.downloadUrl – odkaz bez přihlášení,
 *    platí omezenou dobu (i jen minuty), podporuje Range,
 *  - GET /drives/{drive-id}/items/{id}/thumbnails?select=c1280x800 – náhled vlastní velikosti (poměr stran zachován).
 */
declare(strict_types=1);

const OD_GRAPH_URL = 'https://graph.microsoft.com/v1.0';
const OD_URL_TTL = 240;          // jak dlouho si pamatovat odkaz na náhled (s rezervou proti vypršení)

function od_graph_url(): string { return rtrim((string) config('GRAPH_API_URL', OD_GRAPH_URL), '/'); }

/** 'onedrive:Maminka_tablet/Fotky' → ['onedrive', 'Maminka_tablet/Fotky'] */
function od_split_remote(string $remote): array
{
    $i = strpos($remote, ':');
    if ($i === false || $i === 0) {
        throw new RuntimeException("Neplatný remote „{$remote}“ (čekám např. onedrive:Maminka_tablet/Fotky).");
    }
    return [substr($remote, 0, $i), trim(substr($remote, $i + 1), '/')];
}

/** Sekce remote ze souboru rclone.conf (klíč => hodnota). */
function od_conf(string $name): array
{
    $file = (string) config('RCLONE_CONFIG', '');
    $text = is_readable($file) ? (string) file_get_contents($file) : '';
    $out = [];
    $in = false;
    foreach (preg_split('/\R/', $text) as $line) {
        if (preg_match('/^\s*\[(.+)\]\s*$/', $line, $m)) {
            $in = $m[1] === $name;
        } elseif ($in && preg_match('/^\s*([A-Za-z0-9_]+)\s*=\s*(.*?)\s*$/', $line, $m)) {
            $out[$m[1]] = $m[2];
        }
    }
    if (!$out) {
        throw new RuntimeException("V RCLONE_CONFIG není přihlášení „{$name}“.");
    }
    return $out;
}

/** Platný přístupový token (případně ho nechá rclone obnovit). */
function od_token(string $name, bool $forceRefresh = false): string
{
    static $mem = [];
    if (!$forceRefresh && isset($mem[$name]) && $mem[$name][1] > time() + 60) {
        return $mem[$name][0];
    }
    for ($try = 0; $try < 2; $try++) {
        $tok = json_decode(od_conf($name)['token'] ?? '', true);
        $exp = is_array($tok) ? strtotime((string) ($tok['expiry'] ?? '')) : false;
        if (is_array($tok) && !empty($tok['access_token']) && $exp && $exp > time() + 120 && !($forceRefresh && $try === 0)) {
            $mem[$name] = [$tok['access_token'], $exp];
            return $tok['access_token'];
        }
        // rclone obnoví token a uloží ho do RCLONE_CONFIG
        rclone_exec(rclone_cmd('lsf --max-depth 1 --dirs-only ' . escapeshellarg($name . ':')));
    }
    throw new RuntimeException('Přihlášení k OneDrivu vypršelo nebo chybí – zopakujte přihlášení rclone (docs/DEPLOY.md krok 7).');
}

/** GET na Graph API, vrací dekódovaný JSON. 404 → null. */
function od_get(string $name, string $path): ?array
{
    for ($try = 0; $try < 2; $try++) {
        $ch = curl_init(od_graph_url() . $path);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . od_token($name, $try > 0), 'Accept: application/json'],
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_TIMEOUT => 20,
        ]);
        $body = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
        $err = curl_error($ch);
        curl_close($ch);
        if ($status === 401 && $try === 0) {
            continue; // token mohl právě vypršet → obnovit a zkusit znovu
        }
        if ($status === 404) {
            return null;
        }
        $data = is_string($body) ? json_decode($body, true) : null;
        if ($status !== 200 || !is_array($data)) {
            throw new RuntimeException("OneDrive (Graph) HTTP $status $err " . (is_string($body) ? mb_substr($body, 0, 200) : ''));
        }
        return $data;
    }
    return null;
}

/** Graph adresa položky podle cesty: remote 'onedrive:Maminka_tablet/Fotky' + 'Honza/a.jpg'. */
function od_path_ref(string $remote, string $rel): array
{
    [$name, $base] = od_split_remote($remote);
    $driveId = od_conf($name)['drive_id'] ?? '';
    if ($driveId === '') {
        throw new RuntimeException('V RCLONE_CONFIG chybí drive_id.');
    }
    $full = trim($base . '/' . $rel, '/');
    $enc = implode('/', array_map('rawurlencode', explode('/', $full)));
    return [$name, '/drives/' . rawurlencode($driveId), '/root:/' . $enc];
}

/** Malá souborová cache odkazů (odkazy brzy vyprší). */
function od_cache(string $key, int $ttl, callable $make): ?string
{
    $file = storage_path('cache/od/' . md5($key) . '.json');
    $c = @json_decode((string) @file_get_contents($file), true);
    if (is_array($c) && ($c['until'] ?? 0) > time() && !empty($c['url'])) {
        return $c['url'];
    }
    $url = $make();
    if ($url) {
        @file_put_contents($file, json_encode(['until' => time() + $ttl, 'url' => $url]), LOCK_EX);
    }
    return $url;
}

/** [item id, dočasný odkaz ke stažení] nebo null, když soubor neexistuje. */
function od_item(string $remote, string $rel): ?array
{
    [$name, $drive, $ref] = od_path_ref($remote, $rel);
    $d = od_get($name, $drive . $ref . '?select=id,@microsoft.graph.downloadUrl');
    if (!$d || empty($d['@microsoft.graph.downloadUrl'])) {
        return null;
    }
    return [(string) $d['id'], (string) $d['@microsoft.graph.downloadUrl']];
}

/** Dočasný odkaz ke stažení (nikdy necachovat dlouho – video ho používá celou dobu přehrávání). */
function od_download_url(string $remote, string $rel): ?string
{
    return od_item($remote, $rel)[1] ?? null;
}

/** Odkaz na náhled velikosti 'c1280x800' (zmenšený OneDrivem, i z HEIC a videí). */
function od_thumb_url(string $remote, string $rel, string $size): ?string
{
    return od_cache("thumb|$remote|$rel|$size", OD_URL_TTL, static function () use ($remote, $rel, $size): ?string {
        [$name, $drive, $ref] = od_path_ref($remote, $rel);
        $item = od_get($name, $drive . $ref . '?select=id');
        if (!$item || empty($item['id'])) {
            return null;
        }
        $t = od_get($name, $drive . '/items/' . rawurlencode((string) $item['id']) . '/thumbnails?select=' . rawurlencode($size));
        return $t['value'][0][$size]['url'] ?? null;
    });
}
