<?php
/**
 * Web Push (upozornění do mobilu) bez knihoven: VAPID (RFC 8292, ES256) a šifrování obsahu aes128gcm (RFC 8291).
 * Funguje s Chrome/Androidem i se Safari na iPhonu (iOS 16.4+, appka přidaná na plochu).
 *
 * Klíč VAPID se vytvoří sám při prvním použití (soubor mimo public/, viz VAPID_KEY_FILE v configu).
 * Neplatné odběry (prohlížeč je zrušil – HTTP 404/410) se mažou.
 */
declare(strict_types=1);

const PUSH_TTL = 86400;                 // jak dlouho push služba zprávu drží, když je telefon offline
const PUSH_MAX_FAILS = 5;
// DER hlavička veřejného klíče P-256 (SubjectPublicKeyInfo) – za ni přijde 65 bajtů bodu
const P256_SPKI_PREFIX = '3059301306072a8648ce3d020106082a8648ce3d030107034200';

function b64url_encode(string $bin): string
{
    return rtrim(strtr(base64_encode($bin), '+/', '-_'), '=');
}

function b64url_decode(string $s): string
{
    return (string) base64_decode(strtr($s, '-_', '+/') . str_repeat('=', (4 - strlen($s) % 4) % 4), true);
}

function vapid_key_file(): string
{
    return (string) config('VAPID_KEY_FILE', storage_path('vapid.pem'));
}

/** Soukromý klíč VAPID (vytvoří se, když chybí). */
function vapid_private_key(): OpenSSLAsymmetricKey
{
    static $key = null;
    if ($key) {
        return $key;
    }
    $file = vapid_key_file();
    if (is_file($file)) {
        $key = openssl_pkey_get_private((string) file_get_contents($file));
    }
    if (!$key) {
        $key = openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
        if (!$key || !openssl_pkey_export($key, $pem)) {
            throw new RuntimeException('Nelze vytvořit klíč pro upozornění (OpenSSL).');
        }
        $old = umask(0077);
        file_put_contents($file, $pem);
        umask($old);
    }
    return $key;
}

/** Nekomprimovaný bod P-256 (65 bajtů: 0x04 || X || Y). */
function ec_public_point(OpenSSLAsymmetricKey $key): string
{
    $d = openssl_pkey_get_details($key)['ec'];
    return "\x04" . str_pad($d['x'], 32, "\0", STR_PAD_LEFT) . str_pad($d['y'], 32, "\0", STR_PAD_LEFT);
}

/** Veřejný klíč VAPID pro pushManager.subscribe (applicationServerKey), base64url. */
function vapid_public_key(): string
{
    return b64url_encode(ec_public_point(vapid_private_key()));
}

function ec_public_from_point(string $point): OpenSSLAsymmetricKey
{
    if (strlen($point) !== 65 || $point[0] !== "\x04") {
        throw new InvalidArgumentException('Neplatný veřejný klíč odběru.');
    }
    $pem = "-----BEGIN PUBLIC KEY-----\n" . chunk_split(base64_encode(hex2bin(P256_SPKI_PREFIX) . $point), 64, "\n") . "-----END PUBLIC KEY-----\n";
    $key = openssl_pkey_get_public($pem);
    if (!$key) {
        throw new InvalidArgumentException('Neplatný veřejný klíč odběru.');
    }
    return $key;
}

/** Podpis ES256 z DER (SEQUENCE{r, s}) na 64 bajtů r||s, jak chce JWT. */
function ecdsa_der_to_raw(string $der): string
{
    $pos = 2;                                   // 0x30 len
    if (ord($der[1]) & 0x80) {
        $pos += ord($der[1]) & 0x7f;
    }
    $out = '';
    for ($i = 0; $i < 2; $i++) {
        $len = ord($der[$pos + 1]);
        $int = substr($der, $pos + 2, $len);
        $pos += 2 + $len;
        $out .= str_pad(ltrim($int, "\0"), 32, "\0", STR_PAD_LEFT);
    }
    return $out;
}

/** Hlavička Authorization: vapid t=<JWT>, k=<veřejný klíč>. */
function vapid_authorization(string $endpoint): string
{
    $p = parse_url($endpoint);
    $aud = $p['scheme'] . '://' . $p['host'] . (isset($p['port']) ? ':' . $p['port'] : '');
    $sub = (string) config('VAPID_SUBJECT', '');
    if ($sub === '') {
        $sub = rtrim((string) config('BASE_URL', 'https://localhost'), '/');   // https URL je podle RFC 8292 v pořádku
    }
    $header = b64url_encode(json_encode(['typ' => 'JWT', 'alg' => 'ES256']));
    $claims = b64url_encode(json_encode(['aud' => $aud, 'exp' => time() + 12 * 3600, 'sub' => $sub], JSON_UNESCAPED_SLASHES));
    if (!openssl_sign("$header.$claims", $der, vapid_private_key(), OPENSSL_ALGO_SHA256)) {
        throw new RuntimeException('Podpis VAPID selhal.');
    }
    return "vapid t=$header.$claims." . b64url_encode(ecdsa_der_to_raw($der)) . ', k=' . vapid_public_key();
}

/**
 * Zašifruje obsah pro jeden odběr (RFC 8291, aes128gcm, jeden záznam).
 * $asKey/$salt jdou nastavit jen kvůli testu proti vzorovým hodnotám z RFC.
 */
function webpush_encrypt(string $payload, string $uaPublic, string $authSecret, ?OpenSSLAsymmetricKey $asKey = null, ?string $salt = null): string
{
    $asKey ??= openssl_pkey_new(['private_key_type' => OPENSSL_KEYTYPE_EC, 'curve_name' => 'prime256v1']);
    $salt ??= random_bytes(16);
    $asPublic = ec_public_point($asKey);
    $shared = openssl_pkey_derive(ec_public_from_point($uaPublic), $asKey, 32);
    if ($shared === false) {
        throw new RuntimeException('ECDH selhalo.');
    }
    $hmac = static fn (string $key, string $data) => hash_hmac('sha256', $data, $key, true);
    $prkKey = $hmac($authSecret, $shared);
    $ikm = $hmac($prkKey, "WebPush: info\0" . $uaPublic . $asPublic . "\x01");
    $prk = $hmac($salt, $ikm);
    $cek = substr($hmac($prk, "Content-Encoding: aes128gcm\0\x01"), 0, 16);
    $nonce = substr($hmac($prk, "Content-Encoding: nonce\0\x01"), 0, 12);
    $cipher = openssl_encrypt($payload . "\x02", 'aes-128-gcm', $cek, OPENSSL_RAW_DATA, $nonce, $tag);
    if ($cipher === false) {
        throw new RuntimeException('Šifrování selhalo.');
    }
    return $salt . pack('N', 4096) . chr(65) . $asPublic . $cipher . $tag;
}

/**
 * Pošle jedno upozornění na jeden odběr. Vrací HTTP kód push služby (201 = doručeno), 0 = síťová chyba.
 * @param array{endpoint: string, p256dh: string, auth: string} $sub
 */
function webpush_send(array $sub, array $message): int
{
    $body = webpush_encrypt(json_encode($message, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        b64url_decode($sub['p256dh']), b64url_decode($sub['auth']));
    $ch = curl_init($sub['endpoint']);
    curl_setopt_array($ch, [
        CURLOPT_POST => true,
        CURLOPT_POSTFIELDS => $body,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_TIMEOUT => 10,
        CURLOPT_HTTPHEADER => [
            'Authorization: ' . vapid_authorization($sub['endpoint']),
            'Content-Encoding: aes128gcm',
            'Content-Type: application/octet-stream',
            'TTL: ' . PUSH_TTL,
            'Urgency: high',
        ],
    ]);
    $res = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    if ($code >= 400) {
        app_log('warning', 'Push: služba odmítla upozornění', ['code' => $code, 'host' => parse_url($sub['endpoint'], PHP_URL_HOST), 'body' => mb_substr((string) $res, 0, 200)]);
    }
    curl_close($ch);
    return $code;
}

/** Push služby, kam smí odběr vést (ať server neposílá požadavky kamkoli). */
function push_endpoint_allowed(string $endpoint): bool
{
    $host = (string) parse_url($endpoint, PHP_URL_HOST);
    if (parse_url($endpoint, PHP_URL_SCHEME) !== 'https' || $host === '') {
        return false;
    }
    foreach (['fcm.googleapis.com', 'android.googleapis.com', 'web.push.apple.com', 'updates.push.services.mozilla.com',
              'push.services.mozilla.com', 'notify.windows.com', 'push.apple.com'] as $allowed) {
        if ($host === $allowed || str_ends_with($host, '.' . $allowed)) {
            return true;
        }
    }
    return false;
}

function push_subscribe(int $userId, array $sub, ?string $userAgent): void
{
    $endpoint = (string) ($sub['endpoint'] ?? '');
    $p256dh = (string) ($sub['keys']['p256dh'] ?? '');
    $auth = (string) ($sub['keys']['auth'] ?? '');
    if (!push_endpoint_allowed($endpoint) || strlen($endpoint) > 600) {
        throw new InvalidArgumentException('Tenhle prohlížeč upozornění nepodporuje.');
    }
    if (strlen(b64url_decode($p256dh)) !== 65 || strlen(b64url_decode($auth)) < 16) {
        throw new InvalidArgumentException('Neplatný odběr upozornění.');
    }
    db_query('INSERT INTO push_subscriptions (user_id, endpoint, endpoint_hash, p256dh, auth, user_agent, created_at) VALUES (?, ?, ?, ?, ?, ?, ?)
              ON DUPLICATE KEY UPDATE user_id = VALUES(user_id), p256dh = VALUES(p256dh), auth = VALUES(auth), fail_count = 0',
        [$userId, $endpoint, hash('sha256', $endpoint), $p256dh, $auth, $userAgent ? mb_substr($userAgent, 0, 200) : null, db_datetime(now())]);
}

function push_unsubscribe(int $userId, string $endpoint): void
{
    db_query('DELETE FROM push_subscriptions WHERE user_id = ? AND endpoint_hash = ?', [$userId, hash('sha256', $endpoint)]);
}

/**
 * Upozornění všem zařízením člena rodiny. Chyba push služby nikdy neshodí to, co ho vyvolalo.
 * @param array{title: string, body: string, url?: string, tag?: string} $message
 */
function push_to_user(int $userId, array $message): int
{
    $sent = 0;
    try {
        foreach (db_all('SELECT s.* FROM push_subscriptions s JOIN family_users u ON u.id = s.user_id WHERE s.user_id = ? AND u.active = 1', [$userId]) as $sub) {
            $code = ($sub['kind'] ?? 'web') === 'fcm' ? fcm_send($sub['endpoint'], $message) : webpush_send($sub, $message);
            if ($code >= 200 && $code < 300) {
                $sent++;
                db_query('UPDATE push_subscriptions SET last_ok_at = ?, fail_count = 0 WHERE id = ?', [db_datetime(now()), $sub['id']]);
            } elseif ($code === 404 || $code === 410 || (int) $sub['fail_count'] + 1 >= PUSH_MAX_FAILS) {
                db_query('DELETE FROM push_subscriptions WHERE id = ?', [$sub['id']]);
            } else {
                db_query('UPDATE push_subscriptions SET fail_count = fail_count + 1 WHERE id = ?', [$sub['id']]);
            }
        }
    } catch (Throwable $e) {
        app_log('error', 'Push: ' . $e->getMessage());
    }
    return $sent;
}

/** Upozornění všem, kdo mají v adminu zapnuté „Hlídání tabletu“. */
function push_to_watchers(array $message): int
{
    $sent = 0;
    foreach (db_all('SELECT id FROM family_users WHERE active = 1 AND notify_tablet = 1') as $u) {
        $sent += push_to_user((int) $u['id'], $message);
    }
    return $sent;
}
