<?php
/**
 * Rozvržení stránek administrace.
 */
declare(strict_types=1);

function admin_headers(): void
{
    header('X-Content-Type-Options: nosniff');
    header('X-Frame-Options: DENY');
    header('Referrer-Policy: no-referrer');
    header("Content-Security-Policy: default-src 'self'; img-src 'self' data: https:; style-src 'self'; script-src 'self'; form-action 'self'; frame-ancestors 'none'; base-uri 'none'");
}

function admin_header(string $title, ?array $admin = null): void
{
    admin_headers();
    $current = basename($_SERVER['SCRIPT_NAME'] ?? '');
    $nav = [
        'index.php'      => 'Přehled',
        'events.php'     => 'Kalendář',
        'recipes.php'    => 'Recepty',
        'categories.php' => 'Kategorie',
        'media.php'      => 'Nápady a média',
        'photos.php'     => 'Fotky',
        'library.php'    => 'Naše videa',
        'family.php'     => 'Rodina',
        'facts.php'      => 'Zajímavosti',
        'devices.php'    => 'Zařízení',
        'apk.php'        => 'Aplikace',
        'assistant.php'  => 'Asistent',
        'settings.php'   => 'Nastavení',
    ];
    echo '<!doctype html><html lang="cs"><head><meta charset="utf-8">'
        . '<meta name="viewport" content="width=device-width, initial-scale=1">'
        . '<title>' . e($title) . ' – ' . e(setting('ASSISTANT_NAME')) . ' admin</title>'
        . '<link rel="stylesheet" href="/assets/css/admin.css"></head><body>';
    if ($admin) {
        echo '<header class="top"><strong>' . e(setting('ASSISTANT_NAME')) . '</strong><nav>';
        foreach ($nav as $file => $label) {
            echo '<a href="/admin/' . $file . '"' . ($current === $file ? ' class="active"' : '') . '>' . e($label) . '</a>';
        }
        echo '</nav><form method="post" action="/admin/logout.php" class="logout">' . csrf_field()
            . '<button type="submit">Odhlásit (' . e($admin['username']) . ')</button></form></header>';
    }
    echo '<main>';
    foreach (flash_take() as [$type, $msg]) {
        echo '<div class="flash ' . e($type) . '">' . e($msg) . '</div>';
    }
}

function admin_footer(): void
{
    echo '</main><script src="/assets/js/admin.js"></script></body></html>';
}

function flash(string $type, string $message): void
{
    admin_session_start();
    $_SESSION['flash'][] = [$type, $message];
}

function flash_take(): array
{
    admin_session_start();
    $list = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $list;
}

function redirect(string $url): never
{
    header('Location: ' . $url);
    exit;
}

/** Chybová hláška u pole formuláře. */
function field_error(array $errors, string $field): string
{
    return isset($errors[$field]) ? '<div class="field-error">' . e($errors[$field]) . '</div>' : '';
}

function format_dt(?string $dt, string $empty = '—'): string
{
    if (!$dt) {
        return $empty;
    }
    $d = new DateTimeImmutable($dt);
    return $d->format('j. n. Y G:i');
}

/** „před 3 min“, „před 2 h“… pro přehled zařízení. */
function ago(?string $dt): string
{
    if (!$dt) {
        return 'nikdy';
    }
    $s = time() - strtotime($dt);
    return match (true) {
        $s < 90     => 'právě teď',
        $s < 3600   => 'před ' . round($s / 60) . ' min',
        $s < 86400  => 'před ' . round($s / 3600) . ' h',
        default     => format_dt($dt),
    };
}
