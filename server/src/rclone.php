<?php
/**
 * rclone (https://rclone.org) – čtení z OneDrivu (nebo jiného úložiště, které rclone umí).
 * Používají ho rodinné fotky (RCLONE_PHOTOS_REMOTE) i Naše videa (RCLONE_VIDEO_REMOTE).
 * Přihlášení je v souboru RCLONE_CONFIG (mimo git a public/, zapisovatelný pro www-data –
 * rclone do něj ukládá obnovený token). Návod: docs/DEPLOY.md krok 7.
 */
declare(strict_types=1);

/** Remote + složka z configu, např. 'onedrive:maminka/fotky'. '' = nenastaveno. */
function rclone_remote_for(string $key): string
{
    return trim((string) config($key, ''));
}

function rclone_cmd(string $args): string
{
    $conf = (string) config('RCLONE_CONFIG', '');
    return escapeshellarg((string) config('RCLONE_BIN', 'rclone'))
        . ($conf !== '' ? ' --config ' . escapeshellarg($conf) : '')
        . ' --contimeout 30s --low-level-retries 3 ' . $args;
}

/** Spustí příkaz, vrací [návratový kód, stdout (+ stderr, když $withErrors)]. */
function rclone_exec(string $cmd, bool $withErrors = true): array
{
    $out = [];
    exec($cmd . ($withErrors ? ' 2>&1' : ' 2>/dev/null'), $out, $code);
    return [$code, implode("\n", $out)];
}

/** Cesta k souboru na úložišti („onedrive:maminka/videa“ + „díl.mkv“). */
function rclone_join(string $remote, string $rel): string
{
    return str_ends_with($remote, ':') || str_ends_with($remote, '/') ? $remote . $rel : $remote . '/' . $rel;
}

/**
 * Soubory se zadanými příponami ve složce (i v podsložkách).
 * Položky: Path (relativní k remote), Name, Size, ModTime.
 */
function rclone_list(string $remote, array $extensions): array
{
    [$code, $json] = rclone_exec(rclone_cmd('lsjson -R --files-only --no-mimetype ' . escapeshellarg($remote)), false);
    $items = json_decode($json, true);
    if ($code !== 0 || !is_array($items)) {
        [, $err] = rclone_exec(rclone_cmd('lsf --max-depth 1 ' . escapeshellarg($remote)));
        throw new RuntimeException('rclone nevypsal složku ' . $remote . ': ' . mb_substr(trim($err), -300));
    }
    return array_values(array_filter($items, static fn ($i) =>
        in_array(strtolower(pathinfo((string) ($i['Name'] ?? ''), PATHINFO_EXTENSION)), $extensions, true)));
}

/** Verze souboru – změní se, když ho někdo na úložišti přepíše. */
function rclone_rev(array $item): string
{
    return ($item['Size'] ?? '') . '-' . ($item['ModTime'] ?? '');
}

function rclone_download(string $remote, string $rel, string $dest): void
{
    [$code, $out] = rclone_exec(rclone_cmd('copyto --retries 2 ' . escapeshellarg(rclone_join($remote, $rel)) . ' ' . escapeshellarg($dest)));
    if ($code !== 0 || !is_file($dest)) {
        @unlink($dest);
        throw new RuntimeException('Stažení přes rclone selhalo: ' . mb_substr($out, -300));
    }
}

/** Je rclone nainstalovaný a čitelný soubor s přihlášením? Vrací text chyby, nebo null. */
function rclone_problem(): ?string
{
    [$code] = rclone_exec(rclone_cmd('version'));
    if ($code !== 0) {
        return 'rclone není nainstalovaný';
    }
    $conf = (string) config('RCLONE_CONFIG', '');
    if ($conf !== '' && !is_readable($conf)) {
        return 'nejde přečíst RCLONE_CONFIG';
    }
    return null;
}
