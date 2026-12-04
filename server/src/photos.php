<?php
/**
 * Rodinné fotky: synchronizace z OneDrivu přes rclone (cron/photos_sync.php) a výdej pro tablet.
 * Zpracování: otočení podle EXIF, zmenšení na max 1280×800 + náhled 480×300.
 * HEIC jen přes Imagick s podporou HEIC (libheif); jinak se přeskočí a zaloguje.
 */
declare(strict_types=1);

const PHOTO_NEW_HOURS = 24;
const PHOTOS_SYNC_BATCH = 200;  // fotek na jeden běh cronu (první synchronizace velké složky se rozloží)

function photo_path(string $base, string $size = 'full'): string
{
    return storage_path('photos/' . basename($base) . ($size === 'thumb' ? '_t' : '') . '.jpg');
}

function heic_supported(): bool
{
    static $ok = null;
    if ($ok === null) {
        $ok = class_exists('Imagick') && in_array('HEIC', Imagick::queryFormats('HEI*'), true);
    }
    return $ok;
}

/** Převede HEIC na dočasné JPEG přes Imagick. Vrací cestu, nebo null. */
function heic_to_jpeg(string $src): ?string
{
    if (!heic_supported()) {
        return null;
    }
    try {
        $im = new Imagick($src);
        $im->autoOrient();
        $im->setImageFormat('jpeg');
        $im->setImageCompressionQuality(90);
        $tmp = tempnam(sys_get_temp_dir(), 'heic') . '.jpg';
        $im->writeImage($tmp);
        $im->clear();
        return $tmp;
    } catch (Throwable $e) {
        app_log('warning', 'HEIC převod selhal: ' . $e->getMessage());
        return null;
    }
}

const PHOTO_EXTENSIONS = ['jpg', 'jpeg', 'png', 'webp', 'gif', 'heic', 'heif'];

/** Složka s fotkami na OneDrivu přes rclone, např. 'onedrive:maminka/fotky'. */
function photos_remote(): string { return rclone_remote_for('RCLONE_PHOTOS_REMOTE'); }

/**
 * Od koho fotka je: název první podsložky („Honza/IMG_1.jpg“ → „Honza“).
 * Na tabletu „Nová fotka · Honza“ – jméno se neskloňuje, složky stačí pojmenovat normálně.
 */
function photo_uploader(string $path): ?string
{
    $parts = explode('/', $path);
    return count($parts) > 1 ? mb_substr(trim($parts[0]), 0, 150) ?: null : null;
}

/** Datum pořízení z EXIF (jen JPEG), jinak null. */
function photo_taken_at(string $file): ?string
{
    if (!function_exists('exif_read_data')) {
        return null;
    }
    $exif = @exif_read_data($file);
    $raw = $exif['DateTimeOriginal'] ?? $exif['DateTime'] ?? null;
    if (!is_string($raw) || !preg_match('/^(\d{4}):(\d\d):(\d\d) (\d\d:\d\d:\d\d)/', $raw, $m) || $m[1] < 1990) {
        return null;
    }
    return "$m[1]-$m[2]-$m[3] $m[4]";
}

/**
 * Synchronizace z OneDrivu. Vrací souhrn ['new' => n, 'deleted' => n, 'skipped' => n, 'errors' => [...]].
 * Nové fotky (nejnovější první) mají přednost; jeden běh zpracuje nejvýš PHOTOS_SYNC_BATCH fotek,
 * zbytek dožene další běh cronu.
 */
function photos_sync(): array
{
    $remote = photos_remote();
    if ($remote === '') {
        throw new RuntimeException('Složka s fotkami není nastavená (RCLONE_PHOTOS_REMOTE v config.php).');
    }
    $files = rclone_list($remote, PHOTO_EXTENSIONS);
    usort($files, static fn ($a, $b) => strcmp((string) ($b['ModTime'] ?? ''), (string) ($a['ModTime'] ?? '')));
    $summary = ['new' => 0, 'deleted' => 0, 'skipped' => 0, 'errors' => [], 'remaining' => 0];
    $now = db_datetime(now());
    $seen = [];
    $done = 0;
    // První naplnění (velká složka): fotky dostanou datum z OneDrivu, ať se všechny neukazují jako „nové“
    $importFlag = storage_path('cache/photos_import.done');
    $initial = !is_file($importFlag);

    foreach ($files as $f) {
        $path = (string) $f['Path'];
        if (mb_strlen($path) > 190) {
            $summary['errors'][] = $path . ': příliš dlouhá cesta';
            continue;
        }
        $seen[$path] = true;
        $rev = rclone_rev($f);
        $row = db_one('SELECT id, source_rev, file, skipped, deleted_at FROM photos WHERE source_id = ?', [$path]);
        if ($row && $row['source_rev'] === $rev && ($row['file'] || $row['skipped'])) {
            if ($row['deleted_at']) {
                db_query('UPDATE photos SET deleted_at = NULL, synced_at = ? WHERE id = ?', [$now, $row['id']]);
            }
            continue;
        }
        if ($done >= PHOTOS_SYNC_BATCH) {
            $summary['remaining']++;
            continue;
        }
        $done++;
        try {
            [$base, $w, $h, $skip, $taken] = photo_process($remote, $path, $rev);
        } catch (Throwable $e) {
            $summary['errors'][] = $path . ': ' . $e->getMessage();
            app_log('warning', 'Fotka ' . $path . ': ' . $e->getMessage());
            continue;
        }
        $params = [mb_substr((string) $f['Name'], 0, 255), photo_uploader($path), $taken, $rev, $base, $w, $h, $skip, $now];
        if ($row) {
            if ($row['file'] && $row['file'] !== $base) {
                @unlink(photo_path($row['file']));
                @unlink(photo_path($row['file'], 'thumb'));
            }
            db_query('UPDATE photos SET name = ?, uploader = ?, taken_at = ?, source_rev = ?, file = ?, width = ?, height = ?,
                      skipped = ?, synced_at = ?, deleted_at = NULL WHERE id = ?', [...$params, $row['id']]);
        } else {
            // added_at = kdy jsme fotku poprvé uviděli → podle toho „Nová fotka“ a pořadí na tabletu
            $added = $now;
            if ($initial && ($t = strtotime((string) ($f['ModTime'] ?? ''))) && $t < time()) {
                $added = date('Y-m-d H:i:s', min($t, time() - PHOTO_NEW_HOURS * 3600 - 60));
            }
            db_query('INSERT INTO photos (name, uploader, taken_at, source_rev, file, width, height, skipped, synced_at, source_id, added_at)
                      VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)', [...$params, $path, $added]);
        }
        $skip ? $summary['skipped']++ : $summary['new']++;
    }

    // Smazané na OneDrivu → skrýt (soubor necháme kvůli případnému obnovení)
    foreach (db_all('SELECT id, source_id FROM photos WHERE deleted_at IS NULL') as $p) {
        if (!isset($seen[$p['source_id']])) {
            db_query('UPDATE photos SET deleted_at = ? WHERE id = ?', [$now, $p['id']]);
            $summary['deleted']++;
        }
    }
    if ($initial && !$summary['remaining']) {
        @touch($importFlag);
    }
    return $summary;
}

/** Stáhne a zpracuje jednu fotku. Vrací [základ názvu|null, šířka, výška, důvod přeskočení|null, datum pořízení|null]. */
function photo_process(string $remote, string $path, string $rev): array
{
    $tmp = tempnam(sys_get_temp_dir(), 'pho');
    $src = $tmp;
    try {
        rclone_download($remote, $path, $tmp);
        $taken = photo_taken_at($tmp);
        if (preg_match('/\.hei[cf]$/i', $path)) {
            $src = heic_to_jpeg($tmp);
            if (!$src) {
                app_log('info', 'HEIC přeskočen (Imagick bez podpory HEIC): ' . $path);
                return [null, null, null, 'HEIC – server nemá Imagick s libheif', null];
            }
        }
        $base = 'p' . substr(hash('sha256', $path . '|' . $rev), 0, 16);
        $err = image_save_resized($src, photo_path($base), 1280, 800, 85);
        if ($err) {
            return [null, null, null, $err, null];
        }
        image_save_resized($src, photo_path($base, 'thumb'), 480, 300, 80);
        [$w, $h] = getimagesize(photo_path($base)) ?: [null, null];
        return [$base, $w, $h, null, $taken];
    } finally {
        if ($src && $src !== $tmp) {
            @unlink($src);
        }
        @unlink($tmp);
    }
}

/** Viditelné fotky pro tablet (nejnovější první). */
function photos_visible(int $limit = 300): array
{
    $rows = db_all("SELECT id, file, uploader, added_at, taken_at FROM photos
                    WHERE hidden = 0 AND deleted_at IS NULL AND file IS NOT NULL
                    ORDER BY added_at DESC LIMIT $limit");
    $newSince = now()->modify('-' . PHOTO_NEW_HOURS . ' hours');
    return array_map(static fn ($r) => [
        'id' => (int) $r['id'],
        'url' => '/api/photo.php?id=' . $r['id'] . '&v=' . substr($r['file'], 1, 8),
        'thumb' => '/api/photo.php?id=' . $r['id'] . '&size=thumb&v=' . substr($r['file'], 1, 8),
        'uploader' => $r['uploader'],
        'is_new' => $r['added_at'] && new DateTimeImmutable($r['added_at']) > $newSince,
        'taken_at' => $r['taken_at'],
    ], $rows);
}
