<?php
/**
 * Vydání APK: soubory v public/apk/, metadata v tabulce apk_releases,
 * public/apk/latest.json čte Android aplikace ({versionCode, versionName, url, sha256, size}).
 */
declare(strict_types=1);

function apk_dir(): string
{
    $dir = APP_ROOT . '/public/apk';
    if (!is_dir($dir)) {
        @mkdir($dir, 0775, true);
    }
    return $dir;
}

function apk_latest(): ?array
{
    return db_one('SELECT * FROM apk_releases ORDER BY version_code DESC LIMIT 1');
}

/** Přepíše public/apk/latest.json podle nejnovějšího vydání. */
function apk_write_latest_json(): void
{
    $latest = apk_latest();
    $file = apk_dir() . '/latest.json';
    if (!$latest) {
        @unlink($file);
        return;
    }
    $data = [
        'versionCode' => (int) $latest['version_code'],
        'versionName' => $latest['version_name'],
        'url'         => rtrim((string) config('BASE_URL'), '/') . '/apk/' . $latest['file_name'],
        'sha256'      => $latest['sha256'],
        'size'        => (int) $latest['size_bytes'],
    ];
    file_put_contents($file . '.tmp', json_encode($data, JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT), LOCK_EX);
    rename($file . '.tmp', $file);
}

/** Uloží nahrané APK. Vrací null, nebo chybovou hlášku. */
function apk_store(array $upload, int $versionCode, string $versionName, string $notes): ?string
{
    if (($upload['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
        return 'Soubor se nepodařilo nahrát (zkontrolujte upload_max_filesize v PHP).';
    }
    $head = (string) file_get_contents($upload['tmp_name'], false, null, 0, 4);
    if ($head !== "PK\x03\x04") {
        return 'Soubor není APK (ZIP).';
    }
    if ($versionCode < 1 || !preg_match('/^[0-9A-Za-z.\-]{1,32}$/', $versionName)) {
        return 'Vyplňte versionCode a versionName (např. 3 a 1.0.2).';
    }
    $latest = apk_latest();
    if ($latest && $versionCode <= (int) $latest['version_code']) {
        return 'versionCode musí být vyšší než u posledního vydání (' . $latest['version_code'] . ').';
    }
    $fileName = 'chytrolin-' . $versionCode . '.apk';
    $dest = apk_dir() . '/' . $fileName;
    if (!move_uploaded_file($upload['tmp_name'], $dest) && !rename($upload['tmp_name'], $dest)) {
        return 'APK se nepodařilo uložit do public/apk (práva?).';
    }
    db_query(
        'INSERT INTO apk_releases (version_code, version_name, file_name, sha256, size_bytes, notes, created_at) VALUES (?, ?, ?, ?, ?, ?, ?)',
        [$versionCode, $versionName, $fileName, hash_file('sha256', $dest), filesize($dest), $notes ?: null, db_datetime(now())]
    );
    apk_write_latest_json();
    return null;
}

function apk_delete(int $versionCode): void
{
    $r = db_one('SELECT file_name FROM apk_releases WHERE version_code = ?', [$versionCode]);
    if ($r) {
        @unlink(apk_dir() . '/' . basename($r['file_name']));
        db_query('DELETE FROM apk_releases WHERE version_code = ?', [$versionCode]);
        apk_write_latest_json();
    }
}
