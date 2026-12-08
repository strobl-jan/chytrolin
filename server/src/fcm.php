<?php
/**
 * Upozornění do Android appky Rodina přes Firebase Cloud Messaging (HTTP v1 API).
 *
 * Server: servisní účet Firebase projektu (JSON klíč, TAJNÝ – mimo repo i public/) v configu FCM_SERVICE_ACCOUNT_FILE.
 * Appka: veřejné údaje projektu (FCM_CLIENT) si stáhne z /api/family_push.php, APK je tak bez google-services.json.
 * Přístupový token Google OAuth (platí hodinu) se ukládá do storage/fcm_token.json.
 */
declare(strict_types=1);

const FCM_SCOPE = 'https://www.googleapis.com/auth/firebase.messaging';
const FCM_TOKEN_URI = 'https://oauth2.googleapis.com/token';

/** Obsah JSON klíče servisního účtu, nebo null, když FCM není nastavené. */
function fcm_service_account(): ?array
{
    $file = (string) config('FCM_SERVICE_ACCOUNT_FILE', '');
    if ($file === '' || !is_readable($file)) {
        return null;
    }
    $sa = json_decode((string) file_get_contents($file), true);
    if (!is_array($sa) || empty($sa['client_email']) || empty($sa['private_key']) || empty($sa['project_id'])) {
        app_log('error', 'FCM: neplatný JSON klíč servisního účtu');
        return null;
    }
    return $sa;
}

/** Veřejné údaje pro appku {api_key, app_id, project_id, sender_id}, nebo null. */
function fcm_client_config(): ?array
{
    $c = config('FCM_CLIENT');
    $sa = fcm_service_account();
    if (!is_array($c) || $sa === null) {
        return null;
    }
    $out = [
        'api_key' => (string) ($c['api_key'] ?? ''),
        'app_id' => (string) ($c['app_id'] ?? ''),
        'project_id' => (string) ($c['project_id'] ?? $sa['project_id']),
        'sender_id' => (string) ($c['sender_id'] ?? ''),
    ];
    return in_array('', $out, true) ? null : $out;
}

/** OAuth přístupový token pro FCM (z mezipaměti, nebo nový přes podepsaný JWT). */
function fcm_access_token(array $sa): string
{
    $cache = storage_path('fcm_token.json');
    $cached = is_readable($cache) ? json_decode((string) file_get_contents($cache), true) : null;
    if (is_array($cached) && ($cached['client'] ?? '') === $sa['client_email'] && ($cached['expires'] ?? 0) > time() + 120) {
        return (string) $cached['token'];
    }

    $tokenUri = (string) ($sa['token_uri'] ?? FCM_TOKEN_URI);
    $now = time();
    $header = b64url_encode(json_encode(['alg' => 'RS256', 'typ' => 'JWT']));
    $claims = b64url_encode(json_encode([
        'iss' => $sa['client_email'],
        'scope' => FCM_SCOPE,
        'aud' => $tokenUri,
        'iat' => $now,
        'exp' => $now + 3600,
    ], JSON_UNESCAPED_SLASHES));
    $key = openssl_pkey_get_private((string) $sa['private_key']);
    if ($key === false || !openssl_sign("$header.$claims", $sig, $key, OPENSSL_ALGO_SHA256)) {
        throw new RuntimeException('FCM: klíč servisního účtu nejde použít');
    }
    $jwt = "$header.$claims." . b64url_encode($sig);

    $ch = curl_init($tokenUri);
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => http_build_query(['grant_type' => 'urn:ietf:params:oauth:grant-type:jwt-bearer', 'assertion' => $jwt]),
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_TIMEOUT => 10,
    ]);
    $res = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    curl_close($ch);
    $data = json_decode((string) $res, true);
    if ($code !== 200 || empty($data['access_token'])) {
        throw new RuntimeException('FCM: Google odmítl přihlášení servisního účtu (HTTP ' . $code . ')');
    }

    $old = umask(0077);
    file_put_contents($cache, json_encode([
        'client' => $sa['client_email'],
        'token' => $data['access_token'],
        'expires' => $now + (int) ($data['expires_in'] ?? 3600),
    ]), LOCK_EX);
    umask($old);
    return (string) $data['access_token'];
}

/**
 * Pošle datovou zprávu {title, body, url, tag} na jeden telefon. Appka si z ní sama udělá upozornění.
 * Vrací HTTP kód jako webpush_send: 404 = token už neplatí (appka odinstalovaná), smaže se.
 */
function fcm_send(string $token, array $message): int
{
    $sa = fcm_service_account();
    if ($sa === null) {
        return 503;
    }
    $data = [];
    foreach (['title', 'body', 'url', 'tag'] as $k) {
        if (isset($message[$k]) && $message[$k] !== '') {
            $data[$k] = (string) $message[$k];   // FCM bere v data jen řetězce
        }
    }
    $body = json_encode(['message' => [
        'token' => $token,
        'data' => $data,
        'android' => ['priority' => 'high', 'ttl' => PUSH_TTL . 's'],
    ]], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

    try {
        $access = fcm_access_token($sa);
    } catch (Throwable $e) {
        app_log('error', $e->getMessage());
        return 503;   // chyba na naší straně – odběr se tím nemaže hned
    }
    $ch = curl_init(rtrim((string) config('FCM_API_URL', 'https://fcm.googleapis.com'), '/') . '/v1/projects/' . rawurlencode((string) $sa['project_id']) . '/messages:send');
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => $body,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_TIMEOUT => 10,
        CURLOPT_HTTPHEADER => ['Authorization: Bearer ' . $access, 'Content-Type: application/json'],
    ]);
    $res = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    curl_close($ch);
    if ($code >= 400) {
        $err = json_decode((string) $res, true)['error'] ?? [];
        $status = (string) ($err['status'] ?? '');
        $detail = json_encode($err['details'] ?? []);
        app_log('warning', 'FCM: služba odmítla upozornění', ['code' => $code, 'status' => $status, 'message' => mb_substr((string) ($err['message'] ?? ''), 0, 200)]);
        if ($code === 401) {
            @unlink(storage_path('fcm_token.json'));   // příště nové přihlášení
        }
        // Neplatný nebo zaniklý token zařízení → odběr smazat
        if ($status === 'NOT_FOUND' || str_contains((string) $detail, 'UNREGISTERED')
            || ($status === 'INVALID_ARGUMENT' && stripos((string) ($err['message'] ?? ''), 'registration token') !== false)) {
            return 404;
        }
    }
    return $code;
}

/** Odběr upozornění z Android appky (token zařízení). */
function fcm_subscribe(int $userId, string $token, ?string $userAgent): void
{
    if (!preg_match('/^[A-Za-z0-9_:\-]{20,600}$/', $token)) {
        throw new InvalidArgumentException('Neplatný odběr upozornění.');
    }
    if (fcm_service_account() === null) {
        throw new InvalidArgumentException('Upozornění pro Android nejsou na serveru nastavená.');
    }
    db_query('INSERT INTO push_subscriptions (user_id, kind, endpoint, endpoint_hash, p256dh, auth, user_agent, created_at) VALUES (?, \'fcm\', ?, ?, NULL, NULL, ?, ?)
              ON DUPLICATE KEY UPDATE user_id = VALUES(user_id), kind = \'fcm\', fail_count = 0',
        [$userId, $token, hash('sha256', $token), $userAgent ? mb_substr($userAgent, 0, 200) : null, db_datetime(now())]);
}
