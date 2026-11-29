<?php
/**
 * Drobné pomocné funkce: cesty do storage, logování, escapování.
 */
declare(strict_types=1);

/** Absolutní cesta do storage (složka se případně vytvoří). */
function storage_path(string $sub = ''): string
{
    $base = rtrim((string) config('STORAGE_DIR', APP_ROOT . '/storage'), '/');
    $path = $sub === '' ? $base : $base . '/' . ltrim($sub, '/');
    $dir = str_contains(basename($path), '.') ? dirname($path) : $path;
    if (!is_dir($dir)) {
        @mkdir($dir, 0775, true);
    }
    return $path;
}

/** Zápis do měsíčního logu ve storage/logs. */
function app_log(string $level, string $message, array $context = []): void
{
    $line = sprintf(
        "[%s] %s: %s%s\n",
        date('Y-m-d H:i:s'),
        strtoupper($level),
        $message,
        $context ? ' ' . json_encode($context, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : ''
    );
    @file_put_contents(storage_path('logs/app-' . date('Y-m') . '.log'), $line, FILE_APPEND | LOCK_EX);
}

/** HTML escapování. */
function e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function now(): DateTimeImmutable
{
    return new DateTimeImmutable('now');
}

/** Český název dne v týdnu (1 = pondělí … 7 = neděle). */
function cz_weekday(DateTimeInterface $d): string
{
    static $names = [1 => 'pondělí', 'úterý', 'středa', 'čtvrtek', 'pátek', 'sobota', 'neděle'];
    return $names[(int) $d->format('N')];
}

/** Datum česky, např. „29. listopadu“. */
function cz_date(DateTimeInterface $d): string
{
    static $months = [1 => 'ledna', 'února', 'března', 'dubna', 'května', 'června',
        'července', 'srpna', 'září', 'října', 'listopadu', 'prosince'];
    return (int) $d->format('j') . '. ' . $months[(int) $d->format('n')];
}

function client_ip(): string
{
    return (string) ($_SERVER['REMOTE_ADDR'] ?? '');
}

function is_https(): bool
{
    return (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
        || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https')
        || ((int) ($_SERVER['SERVER_PORT'] ?? 0) === 443);
}
