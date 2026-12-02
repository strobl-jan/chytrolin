<?php
/**
 * Google Drive přes service account – čisté curl, bez knihoven.
 * Ověřeno v dokumentaci 11/2026:
 *  - JWT {"alg":"RS256","typ":"JWT"}, claims iss/scope/aud/exp/iat, aud = https://oauth2.googleapis.com/token, exp max. +1 h
 *  - POST https://oauth2.googleapis.com/token, grant_type=urn:ietf:params:oauth:grant-type:jwt-bearer, assertion=JWT
 *  - GET https://www.googleapis.com/drive/v3/files (q, fields, pageSize ≤ 1000, pageToken, supportsAllDrives, includeItemsFromAllDrives)
 *  - stažení obsahu: GET …/files/{id}?alt=media
 * Klíč (JSON) leží mimo public/ a nikdy se necommituje.
 */
declare(strict_types=1);

const DRIVE_SCOPE = 'https://www.googleapis.com/auth/drive.readonly';
const DRIVE_TOKEN_URL = 'https://oauth2.googleapis.com/token';
const DRIVE_FILES_URL = 'https://www.googleapis.com/drive/v3/files';

// Adresy jdou v config.php přepsat jen kvůli testům (mock serveru)
function drive_token_url(): string { return (string) config('DRIVE_TOKEN_URL', DRIVE_TOKEN_URL); }
function drive_files_url(): string { return (string) config('DRIVE_FILES_URL', DRIVE_FILES_URL); }

function b64url(string $data): string
{
    return rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
}

function drive_key(): array
{
    $path = (string) config('DRIVE_KEY_FILE', '');
    if ($path === '' || !is_readable($path)) {
        throw new RuntimeException('Chybí klíč service accountu (DRIVE_KEY_FILE v config.php).');
    }
    $key = json_decode((string) file_get_contents($path), true);
    if (!is_array($key) || empty($key['client_email']) || empty($key['private_key'])) {
        throw new RuntimeException('Klíč service accountu je neplatný.');
    }
    return $key;
}

/** Přístupový token (cache ve storage, platí 1 h). */
function drive_access_token(): string
{
    $cacheFile = storage_path('cache/drive-token.json');
    $cached = is_file($cacheFile) ? json_decode((string) file_get_contents($cacheFile), true) : null;
    if ($cached && ($cached['expires_at'] ?? 0) > time() + 120) {
        return $cached['access_token'];
    }
    $key = drive_key();
    $now = time();
    $header = b64url(json_encode(['alg' => 'RS256', 'typ' => 'JWT']));
    $claims = b64url(json_encode([
        'iss' => $key['client_email'],
        'scope' => DRIVE_SCOPE,
        'aud' => DRIVE_TOKEN_URL,
        'iat' => $now,
        'exp' => $now + 3600,
    ]));
    $signature = '';
    if (!openssl_sign("$header.$claims", $signature, $key['private_key'], OPENSSL_ALGO_SHA256)) {
        throw new RuntimeException('Podpis JWT selhal (openssl).');
    }
    $jwt = "$header.$claims." . b64url($signature);

    $res = drive_http('POST', drive_token_url(), null, http_build_query([
        'grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer',
        'assertion' => $jwt,
    ]));
    $data = json_decode($res, true);
    if (empty($data['access_token'])) {
        throw new RuntimeException('Google nevydal token: ' . substr($res, 0, 200));
    }
    file_put_contents($cacheFile, json_encode([
        'access_token' => $data['access_token'],
        'expires_at' => $now + (int) ($data['expires_in'] ?? 3600),
    ]), LOCK_EX);
    @chmod($cacheFile, 0600);
    return $data['access_token'];
}

/** HTTP požadavek; vrací tělo, při chybě výjimka. $sink = cesta pro uložení binárních dat. */
function drive_http(string $method, string $url, ?string $token, ?string $body = null, ?string $sink = null, int $timeout = 180): string
{
    $ch = curl_init($url);
    $headers = [];
    if ($token) {
        $headers[] = 'Authorization: Bearer ' . $token;
    }
    if ($body !== null) {
        $headers[] = 'Content-Type: application/x-www-form-urlencoded';
    }
    $fp = null;
    $opts = [
        CURLOPT_CUSTOMREQUEST  => $method,
        CURLOPT_HTTPHEADER     => $headers,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_TIMEOUT        => $sink ? $timeout : 30,   // 0 = bez limitu (velká videa)
        CURLOPT_FOLLOWLOCATION => true,
    ];
    if ($sink) {
        // Spadlé spojení poznat podle rychlosti, ne podle celkového času
        $opts[CURLOPT_LOW_SPEED_LIMIT] = 1024;
        $opts[CURLOPT_LOW_SPEED_TIME] = 120;
    }
    if ($body !== null) {
        $opts[CURLOPT_POSTFIELDS] = $body;
    }
    if ($sink) {
        $fp = fopen($sink, 'wb');
        $opts[CURLOPT_FILE] = $fp;
    } else {
        $opts[CURLOPT_RETURNTRANSFER] = true;
    }
    curl_setopt_array($ch, $opts);
    $out = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $err = curl_error($ch);
    curl_close($ch);
    if ($fp) {
        fclose($fp);
    }
    if ($out === false || $status >= 400) {
        if ($sink) {
            @unlink($sink);
        }
        throw new RuntimeException("Drive HTTP $status $err " . (is_string($out) ? substr($out, 0, 200) : ''));
    }
    return $sink ? '' : (string) $out;
}

/** Všechny obrázky ve složce (bez koše). */
function drive_list_images(string $folderId): array
{
    return drive_list($folderId, "mimeType contains 'image/'",
        'id,name,mimeType,createdTime,modifiedTime,md5Checksum,size,lastModifyingUser(displayName),imageMediaMetadata(time)');
}

/** Soubory ve složce podle filtru typu (bez koše). */
function drive_list(string $folderId, string $mimeClause, string $fields): array
{
    if (!preg_match('/^[A-Za-z0-9_\-]{10,}$/', $folderId)) {
        throw new RuntimeException('Neplatné ID složky na Disku.');
    }
    $token = drive_access_token();
    $files = [];
    $pageToken = null;
    do {
        $params = [
            'q' => "'$folderId' in parents and $mimeClause and trashed = false",
            'fields' => "nextPageToken,files($fields)",
            'pageSize' => 500,
            'supportsAllDrives' => 'true',
            'includeItemsFromAllDrives' => 'true',
            'orderBy' => 'createdTime desc',
        ];
        if ($pageToken) {
            $params['pageToken'] = $pageToken;
        }
        $data = json_decode(drive_http('GET', drive_files_url() . '?' . http_build_query($params), $token), true);
        $files = array_merge($files, $data['files'] ?? []);
        $pageToken = $data['nextPageToken'] ?? null;
    } while ($pageToken && count($files) < 5000);
    return $files;
}

function drive_download(string $fileId, string $dest, int $timeout = 180): void
{
    drive_http('GET', drive_files_url() . '/' . rawurlencode($fileId) . '?alt=media&supportsAllDrives=true', drive_access_token(), null, $dest, $timeout);
}
