<?php
/**
 * Rodinné fotky: synchronizace z Disku (cron/drive_sync.php) a výdej pro tablet.
 * Zpracování: otočení podle EXIF, zmenšení na max 1280×800 + náhled 480×300.
 * HEIC jen přes Imagick s podporou HEIC (libheif); jinak se přeskočí a zaloguje.
 */
declare(strict_types=1);

const PHOTO_NEW_HOURS = 24;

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

/**
 * Synchronizace. Vrací souhrn ['new' => n, 'deleted' => n, 'skipped' => n, 'errors' => [...]].
 */
function photos_sync(): array
{
    $folder = (string) config('DRIVE_FOLDER_ID', '');
    $files = drive_list_images($folder);
    $summary = ['new' => 0, 'deleted' => 0, 'skipped' => 0, 'errors' => []];
    $now = db_datetime(now());
    $seen = [];

    foreach ($files as $f) {
        $seen[] = $f['id'];
        $row = db_one('SELECT id, md5, file, skipped, deleted_at FROM photos WHERE drive_id = ?', [$f['id']]);
        $changed = $row && ($f['md5Checksum'] ?? null) && $row['md5'] !== ($f['md5Checksum'] ?? null);
        if ($row && !$changed && ($row['file'] || $row['skipped'])) {
            if ($row['deleted_at']) {
                db_query('UPDATE photos SET deleted_at = NULL, synced_at = ? WHERE id = ?', [$now, $row['id']]);
            }
            continue;
        }
        try {
            [$base, $w, $h, $skip] = photo_process($f);
        } catch (Throwable $e) {
            $summary['errors'][] = $f['name'] . ': ' . $e->getMessage();
            app_log('warning', 'Fotka ' . $f['name'] . ': ' . $e->getMessage());
            continue;
        }
        $created = isset($f['createdTime']) ? date('Y-m-d H:i:s', strtotime($f['createdTime'])) : $now;
        $taken = null;
        if (!empty($f['imageMediaMetadata']['time']) && ($t = strtotime(str_replace(':', '-', substr($f['imageMediaMetadata']['time'], 0, 10)) . substr($f['imageMediaMetadata']['time'], 10)))) {
            $taken = date('Y-m-d H:i:s', $t);
        }
        $params = [mb_substr($f['name'], 0, 255), mb_substr((string) ($f['lastModifyingUser']['displayName'] ?? ''), 0, 150) ?: null,
            $created, $taken, $f['md5Checksum'] ?? null, $base, $w, $h, $skip, $now];
        if ($row) {
            if ($row['file'] && $row['file'] !== $base) {
                @unlink(photo_path($row['file']));
                @unlink(photo_path($row['file'], 'thumb'));
            }
            db_query('UPDATE photos SET name = ?, uploader = ?, drive_created = ?, taken_at = ?, md5 = ?, file = ?, width = ?, height = ?,
                      skipped = ?, synced_at = ?, deleted_at = NULL WHERE id = ?', [...$params, $row['id']]);
        } else {
            db_query('INSERT INTO photos (name, uploader, drive_created, taken_at, md5, file, width, height, skipped, synced_at, drive_id)
                      VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)', [...$params, $f['id']]);
        }
        $skip ? $summary['skipped']++ : $summary['new']++;
    }

    // Smazané na Disku → skrýt (soubor necháme kvůli případnému obnovení)
    $active = db_all('SELECT id, drive_id FROM photos WHERE deleted_at IS NULL');
    $seenSet = array_flip($seen);
    foreach ($active as $p) {
        if (!isset($seenSet[$p['drive_id']])) {
            db_query('UPDATE photos SET deleted_at = ? WHERE id = ?', [$now, $p['id']]);
            $summary['deleted']++;
        }
    }
    return $summary;
}

/** Stáhne a zpracuje jednu fotku. Vrací [základ názvu|null, šířka, výška, důvod přeskočení|null]. */
function photo_process(array $f): array
{
    $tmp = tempnam(sys_get_temp_dir(), 'drv');
    try {
        drive_download($f['id'], $tmp);
        $src = $tmp;
        $mime = (string) ($f['mimeType'] ?? '');
        if (in_array($mime, ['image/heic', 'image/heif'], true) || preg_match('/\.hei[cf]$/i', (string) $f['name'])) {
            $src = heic_to_jpeg($tmp);
            if (!$src) {
                app_log('info', 'HEIC přeskočen (Imagick bez podpory HEIC): ' . $f['name']);
                return [null, null, null, 'HEIC – server nemá Imagick s libheif'];
            }
        }
        $base = 'p' . substr(hash('sha256', $f['id'] . ($f['md5Checksum'] ?? '')), 0, 16);
        $err = image_save_resized($src, photo_path($base), 1280, 800, 85);
        if ($err) {
            return [null, null, null, $err];
        }
        image_save_resized($src, photo_path($base, 'thumb'), 480, 300, 80);
        [$w, $h] = getimagesize(photo_path($base)) ?: [null, null];
        if ($src !== $tmp) {
            @unlink($src);
        }
        return [$base, $w, $h, null];
    } finally {
        @unlink($tmp);
    }
}

/** Viditelné fotky pro tablet (nejnovější první). */
function photos_visible(int $limit = 300): array
{
    $rows = db_all("SELECT id, file, uploader, drive_created, taken_at FROM photos
                    WHERE hidden = 0 AND deleted_at IS NULL AND file IS NOT NULL
                    ORDER BY drive_created DESC LIMIT $limit");
    $newSince = now()->modify('-' . PHOTO_NEW_HOURS . ' hours');
    return array_map(static fn ($r) => [
        'id' => (int) $r['id'],
        'url' => '/api/photo.php?id=' . $r['id'] . '&v=' . substr($r['file'], 1, 8),
        'thumb' => '/api/photo.php?id=' . $r['id'] . '&size=thumb&v=' . substr($r['file'], 1, 8),
        'uploader' => $r['uploader'],
        'is_new' => $r['drive_created'] && new DateTimeImmutable($r['drive_created']) > $newSince,
        'taken_at' => $r['taken_at'],
    ], $rows);
}
