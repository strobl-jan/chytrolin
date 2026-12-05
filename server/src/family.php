<?php
/**
 * Rodinná appka v mobilu (/rodina/): účty rodiny a jejich přihlášení.
 * Přihlášení: jméno + heslo (password_hash), pak dlouhodobý náhodný token v cookie (HttpOnly, Secure,
 * SameSite=Lax); v DB jen jeho sha256. Zápisy vyžadují hlavičku X-Chytrolin (jako tablet) → ochrana proti CSRF.
 * Účty zakládá Jan v adminu → Rodina.
 */
declare(strict_types=1);

const FAMILY_COOKIE = 'chytrolin_family';
const FAMILY_SESSION_DAYS = 180;
/** Co smí člen rodiny (sloupce family_users). notify_tablet = dostává upozornění, když je s tabletem něco v nepořádku. */
const FAMILY_PERMISSIONS = ['can_calendar' => 'Kalendář', 'can_photos' => 'Fotky', 'can_messages' => 'Zprávy',
    'can_shopping' => 'Nákup', 'notify_tablet' => 'Hlídání tabletu (upozornění)'];

function family_cookie(string $value, int $expires): void
{
    setcookie(FAMILY_COOKIE, $value, [
        'expires' => $expires, 'path' => '/', 'secure' => is_https(), 'httponly' => true, 'samesite' => 'Lax',
    ]);
}

/** Vrací null při úspěchu, jinak chybovou hlášku. */
function family_login(string $username, string $password): ?string
{
    if (($wait = login_locked_seconds()) > 0) {
        return 'Příliš mnoho pokusů. Zkus to za ' . ceil($wait / 60) . ' min.';
    }
    $user = db_one('SELECT * FROM family_users WHERE username = ? AND active = 1', [mb_strtolower(trim($username))]);
    if (!$user || !password_verify($password, $user['password_hash'])) {
        login_register_failure('rodina:' . $username);
        return 'Špatné jméno nebo heslo.';
    }
    if (password_needs_rehash($user['password_hash'], PASSWORD_DEFAULT)) {
        db_query('UPDATE family_users SET password_hash = ? WHERE id = ?', [password_hash($password, PASSWORD_DEFAULT), $user['id']]);
    }
    login_reset_failures();
    $token = bin2hex(random_bytes(32));
    $now = now();
    $expires = $now->modify('+' . FAMILY_SESSION_DAYS . ' days');
    db_query('INSERT INTO family_sessions (user_id, token_hash, user_agent, created_at, last_seen_at, expires_at) VALUES (?, ?, ?, ?, ?, ?)',
        [$user['id'], hash('sha256', $token), mb_substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 200),
         db_datetime($now), db_datetime($now), db_datetime($expires)]);
    db_query('UPDATE family_users SET last_login_at = ? WHERE id = ?', [db_datetime($now), $user['id']]);
    family_cookie($token, $expires->getTimestamp());
    return null;
}

/** Přihlášený člen rodiny (nebo null). Platnost se při používání prodlužuje. */
function current_family(): ?array
{
    static $cache = false;
    if ($cache !== false) {
        return $cache;
    }
    $token = (string) ($_COOKIE[FAMILY_COOKIE] ?? '');
    if (!preg_match('/^[a-f0-9]{64}$/', $token)) {
        return $cache = null;
    }
    $row = db_one('SELECT s.id AS session_id, s.last_seen_at, u.id, u.name, u.username, u.can_calendar, u.can_photos, u.can_messages,
                          u.can_shopping, u.notify_tablet
                   FROM family_sessions s JOIN family_users u ON u.id = s.user_id
                   WHERE s.token_hash = ? AND s.expires_at > ? AND u.active = 1', [hash('sha256', $token), db_datetime(now())]);
    if (!$row) {
        return $cache = null;
    }
    if (time() - strtotime($row['last_seen_at']) > 3600) {
        $expires = now()->modify('+' . FAMILY_SESSION_DAYS . ' days');
        db_query('UPDATE family_sessions SET last_seen_at = ?, expires_at = ? WHERE id = ?',
            [db_datetime(now()), db_datetime($expires), $row['session_id']]);
        family_cookie($token, $expires->getTimestamp());
    }
    return $cache = $row;
}

/** Pro API rodinné appky: přihlášení + volitelně oprávnění; zápisy jen s hlavičkou aplikace. */
function require_family(?string $permission = null): array
{
    $user = current_family();
    if (!$user) {
        json_error('Nejsi přihlášený.', 401);
    }
    if ($permission && empty($user[$permission])) {
        json_error('K tomuhle nemáš oprávnění (nastavuje Jan v adminu).', 403);
    }
    if (request_method() !== 'GET') {
        require_app_header();
    }
    return $user;
}

function family_logout(): void
{
    $token = (string) ($_COOKIE[FAMILY_COOKIE] ?? '');
    if ($token !== '') {
        db_query('DELETE FROM family_sessions WHERE token_hash = ?', [hash('sha256', $token)]);
    }
    family_cookie('', time() - 3600);
}

/** Veřejná data o přihlášeném pro appku. */
function family_public(array $u): array
{
    return [
        'name' => $u['name'],
        'can' => [
            'calendar' => (bool) $u['can_calendar'],
            'photos' => (bool) $u['can_photos'] && photos_remote() !== '',
            'messages' => (bool) $u['can_messages'],
            'shopping' => (bool) $u['can_shopping'],
        ],
        'notify_tablet' => (bool) $u['notify_tablet'],
        'mom' => mom_name(),
    ];
}

/** Název podsložky fotek podle jména (bez znaků, které OneDrive nebo cesty nesnesou). */
function family_folder_name(string $name): string
{
    $n = trim(preg_replace('/[\\\\\/:*?"<>|#%\x00-\x1f]+/u', ' ', $name));
    return mb_substr($n !== '' ? $n : 'Rodina', 0, 60);
}

/** Jak se máma ukáže rodině („Máma ti poslala odpověď“). Nastavuje se v configu (MOM_NAME). */
function mom_name(): string
{
    return (string) config('MOM_NAME', 'Máma');
}
