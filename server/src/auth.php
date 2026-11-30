<?php
/**
 * Autentizace: token zařízení (tablet) a přihlášení admina (session + CSRF).
 */
declare(strict_types=1);

const DEVICE_COOKIE = 'chytrolin_device';
const ADMIN_SESSION = 'chytrolin_admin';
const ADMIN_IDLE_SECONDS = 8 * 3600;
const LOGIN_MAX_FAILS = 5;
const LOGIN_LOCK_SECONDS = 15 * 60;

// ---------------------------------------------------------------- zařízení

function device_token_hash(string $token): string
{
    return hash('sha256', $token);
}

function device_generate_token(): string
{
    return bin2hex(random_bytes(24));
}

/** Token z hlavičky Authorization: Bearer … nebo z cookie. */
function device_token_from_request(): ?string
{
    $auth = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
    if (preg_match('/^Bearer\s+([a-f0-9]{48})$/i', $auth, $m)) {
        return strtolower($m[1]);
    }
    $cookie = $_COOKIE[DEVICE_COOKIE] ?? '';
    return preg_match('/^[a-f0-9]{48}$/', $cookie) ? $cookie : null;
}

/** Nový 6místný párovací kód pro zařízení (platí 30 minut). Vrací kód v čitelné podobě. */
function device_new_pair_code(int $deviceId): string
{
    $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    db_query('UPDATE devices SET pair_code_hash = ?, pair_code_expires = ? WHERE id = ?',
        [hash('sha256', $code), db_datetime(now()->modify('+30 minutes')), $deviceId]);
    return $code;
}

/**
 * Spáruje zařízení kódem: vydá nový token (starý přestane platit) a uloží ho do cookie.
 * Vrací null při úspěchu, jinak chybovou hlášku.
 */
function device_pair_with_code(string $code): ?string
{
    if (($wait = login_locked_seconds()) > 0) {
        return 'Příliš mnoho pokusů. Zkuste to za ' . ceil($wait / 60) . ' min.';
    }
    $code = preg_replace('/\D/', '', $code) ?? '';
    $device = strlen($code) === 6
        ? db_one('SELECT id FROM devices WHERE pair_code_hash = ? AND pair_code_expires > ?', [hash('sha256', $code), db_datetime(now())])
        : null;
    if (!$device) {
        login_register_failure('pair_code');
        return 'Kód nesedí nebo už vypršel. Vytvořte v administraci nový.';
    }
    login_reset_failures();
    $token = device_generate_token();
    db_query('UPDATE devices SET token_hash = ?, pair_code_hash = NULL, pair_code_expires = NULL WHERE id = ?',
        [device_token_hash($token), $device['id']]);
    device_set_cookie($token);
    return null;
}

function device_by_token(string $token): ?array
{
    return db_one('SELECT * FROM devices WHERE token_hash = ?', [device_token_hash($token)]);
}

function current_device(): ?array
{
    static $device = false;
    if ($device === false) {
        $token = device_token_from_request();
        $device = $token ? device_by_token($token) : null;
    }
    return $device;
}

/** Uloží cookie zařízení (prohlížeče ji drží max. ~400 dní, proto ji obnovujeme). */
function device_set_cookie(string $token): void
{
    setcookie(DEVICE_COOKIE, $token, [
        'expires'  => time() + 365 * 86400,
        'path'     => '/',
        'secure'   => is_https(),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
}

/** Vyžaduje spárované zařízení; jinak 401. Zaznamená „naposledy online“. */
function require_device(): array
{
    $device = current_device();
    if (!$device) {
        json_error('Tablet není spárovaný.', 401);
    }
    $last = $device['last_seen_at'] ? strtotime($device['last_seen_at']) : 0;
    if (time() - $last >= 60) {
        db_query('UPDATE devices SET last_seen_at = ?, last_ip = ? WHERE id = ?',
            [db_datetime(now()), client_ip(), $device['id']]);
    }
    return $device;
}

// ---------------------------------------------------------------- admin

function admin_session_start(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }
    session_name(ADMIN_SESSION);
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'secure'   => is_https(),
        'httponly' => true,
        'samesite' => 'Strict',
    ]);
    session_start();
}

function current_admin(): ?array
{
    admin_session_start();
    $id = $_SESSION['admin_id'] ?? null;
    if (!$id) {
        return null;
    }
    if (time() - (int) ($_SESSION['admin_seen'] ?? 0) > ADMIN_IDLE_SECONDS) {
        admin_logout();
        return null;
    }
    $_SESSION['admin_seen'] = time();
    return db_one('SELECT id, username FROM admin_users WHERE id = ?', [$id]);
}

/** Pro stránky adminu: nepřihlášeného přesměruje na login. */
function require_admin(): array
{
    $admin = current_admin();
    if (!$admin) {
        header('Location: /admin/login.php');
        exit;
    }
    return $admin;
}

function admin_logout(): void
{
    admin_session_start();
    $_SESSION = [];
    session_destroy();
}

/** Soubor s počtem neúspěšných přihlášení pro danou IP. */
function login_throttle_file(): string
{
    return storage_path('cache/login-' . hash('sha256', client_ip()) . '.json');
}

function login_locked_seconds(): int
{
    $file = login_throttle_file();
    $data = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;
    if (!$data || ($data['fails'] ?? 0) < LOGIN_MAX_FAILS) {
        return 0;
    }
    return max(0, (int) $data['last'] + LOGIN_LOCK_SECONDS - time());
}

/** Zaznamená neúspěšný pokus (přihlášení nebo PIN) a chvíli počká. */
function login_register_failure(string $what): void
{
    $file = login_throttle_file();
    $data = is_file($file) ? json_decode((string) file_get_contents($file), true) : [];
    $fails = (time() - (int) ($data['last'] ?? 0) > LOGIN_LOCK_SECONDS) ? 0 : (int) ($data['fails'] ?? 0);
    file_put_contents($file, json_encode(['fails' => $fails + 1, 'last' => time()]), LOCK_EX);
    app_log('warning', 'Neúspěšný pokus', ['what' => $what, 'ip' => client_ip()]);
    usleep(500_000);
}

function login_reset_failures(): void
{
    @unlink(login_throttle_file());
}

/** Vrací null při úspěchu, jinak chybovou hlášku. */
function admin_attempt_login(string $username, string $password): ?string
{
    if (($wait = login_locked_seconds()) > 0) {
        return 'Příliš mnoho pokusů. Zkuste to za ' . ceil($wait / 60) . ' min.';
    }
    $user = db_one('SELECT * FROM admin_users WHERE username = ?', [$username]);
    if (!$user || !password_verify($password, $user['password_hash'])) {
        login_register_failure('admin:' . $username);
        return 'Špatné jméno nebo heslo.';
    }
    if (password_needs_rehash($user['password_hash'], PASSWORD_DEFAULT)) {
        db_query('UPDATE admin_users SET password_hash = ? WHERE id = ?',
            [password_hash($password, PASSWORD_DEFAULT), $user['id']]);
    }
    login_reset_failures();
    admin_session_start();
    session_regenerate_id(true);
    $_SESSION['admin_id'] = (int) $user['id'];
    $_SESSION['admin_seen'] = time();
    db_query('UPDATE admin_users SET last_login_at = ? WHERE id = ?', [db_datetime(now()), $user['id']]);
    return null;
}

// ---------------------------------------------------------------- CSRF

function csrf_token(): string
{
    admin_session_start();
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">';
}

/** Ověří CSRF token u POST požadavku, jinak skončí s chybou 403. */
function csrf_verify(): void
{
    admin_session_start();
    $sent = (string) ($_POST['csrf'] ?? '');
    if ($sent === '' || empty($_SESSION['csrf']) || !hash_equals($_SESSION['csrf'], $sent)) {
        http_response_code(403);
        exit('Neplatný bezpečnostní token formuláře. Vraťte se zpět a načtěte stránku znovu.');
    }
}
