<?php
/**
 * Rodinné fotky z OneDrivu (RCLONE_PHOTOS_REMOTE). Server si pamatuje jen seznam (cesta, od koho, kdy přibyla);
 * samotné obrázky tablet načítá přímo od Microsoftu – zmenšené OneDrivem (i z HEIC), viz api/photo.php.
 * Cron: cron/photos_sync.php.
 */
declare(strict_types=1);

const PHOTO_NEW_HOURS = 24;
const PHOTO_EXTENSIONS = ['jpg', 'jpeg', 'png', 'webp', 'gif', 'heic', 'heif'];
const PHOTO_SIZES = ['full' => 'c1280x800', 'thumb' => 'c480x300'];

/** Složka s fotkami na OneDrivu, např. 'onedrive:Maminka_tablet/Fotky'. */
function photos_remote(): string { return rclone_remote_for('RCLONE_PHOTOS_REMOTE'); }

/** Od koho fotka je: název první podsložky („Honza/IMG_1.jpg“ → „Honza“; neskloňuje se). */
function photo_uploader(string $path): ?string
{
    $parts = explode('/', $path);
    return count($parts) > 1 ? mb_substr(trim($parts[0]), 0, 150) ?: null : null;
}

/**
 * Synchronizace seznamu (nic se nestahuje). Vrací ['new' => n, 'deleted' => n, 'errors' => [...]].
 */
function photos_sync(): array
{
    $remote = photos_remote();
    if ($remote === '') {
        throw new RuntimeException('Složka s fotkami není nastavená (RCLONE_PHOTOS_REMOTE v config.php).');
    }
    media_cleanup_legacy();
    $files = rclone_list($remote, PHOTO_EXTENSIONS);
    $summary = ['new' => 0, 'deleted' => 0, 'errors' => []];
    $now = db_datetime(now());
    // První naplnění: fotky dostanou datum z OneDrivu, ať se všechny neukazují jako „nové“
    $initial = !db_one('SELECT 1 FROM photos LIMIT 1');
    $seen = [];

    foreach ($files as $f) {
        $path = (string) $f['Path'];
        if (mb_strlen($path) > 190) {
            $summary['errors'][] = $path . ': příliš dlouhá cesta';
            continue;
        }
        $seen[$path] = true;
        $rev = rclone_rev($f);
        $row = db_one('SELECT id, source_rev FROM photos WHERE source_id = ?', [$path]);
        if ($row) {
            if ($row['source_rev'] !== $rev) {
                db_query('UPDATE photos SET source_rev = ?, uploader = ?, synced_at = ? WHERE id = ?',
                    [$rev, photo_uploader($path), $now, $row['id']]);
            }
            continue;
        }
        $added = $now;
        if ($initial && ($t = strtotime((string) ($f['ModTime'] ?? ''))) && $t < time()) {
            $added = date('Y-m-d H:i:s', min($t, time() - PHOTO_NEW_HOURS * 3600 - 60));
        }
        db_query('INSERT INTO photos (source_id, source_rev, name, uploader, added_at, synced_at) VALUES (?, ?, ?, ?, ?, ?)',
            [$path, $rev, mb_substr((string) $f['Name'], 0, 255), photo_uploader($path), $added, $now]);
        $summary['new']++;
    }

    // Smazané na OneDrivu → pryč i ze seznamu (fotky nahrané z rodinné appky během běhu nechat)
    foreach (db_all('SELECT id, source_id FROM photos WHERE synced_at < ?', [$now]) as $p) {
        if (!isset($seen[$p['source_id']])) {
            db_query('DELETE FROM photos WHERE id = ?', [$p['id']]);
            $summary['deleted']++;
        }
    }
    return $summary;
}

/** Odkaz na zmenšenou fotku přímo na OneDrivu (platí jen pár minut). */
function photo_image_url(array $row, string $size = 'full'): ?string
{
    return od_thumb_url(photos_remote(), (string) $row['source_id'], PHOTO_SIZES[$size] ?? PHOTO_SIZES['full']);
}

/** Viditelné fotky pro tablet (nejnovější první). */
function photos_visible(int $limit = 300): array
{
    $rows = db_all("SELECT id, source_rev, uploader, added_at, liked_at FROM photos WHERE hidden = 0 ORDER BY added_at DESC LIMIT $limit");
    $newSince = now()->modify('-' . PHOTO_NEW_HOURS . ' hours');
    return array_map(static function ($r) use ($newSince) {
        $v = substr(md5((string) $r['source_rev']), 0, 8);
        return [
            'id' => (int) $r['id'],
            'url' => '/api/photo.php?id=' . $r['id'] . '&v=' . $v,
            'thumb' => '/api/photo.php?id=' . $r['id'] . '&size=thumb&v=' . $v,
            'uploader' => $r['uploader'],
            'is_new' => $r['added_at'] && new DateTimeImmutable($r['added_at']) > $newSince,
            'liked' => $r['liked_at'] !== null,
        ];
    }, $rows);
}

/**
 * Úklid kopií z doby, kdy server fotky a videa ukládal (do 12/2026). Na serveru teď nic takového nemá být.
 */
function media_cleanup_legacy(): void
{
    foreach ([storage_path('photos'), storage_path('library')] as $dir) {
        foreach (glob($dir . '/*.{jpg,mp4}', GLOB_BRACE) ?: [] as $f) {
            @unlink($f);
        }
    }
}

/**
 * Máma dala / vzala srdíčko. Kdo fotku poslal (z appky, nebo podle složky = jména), dostane upozornění.
 */
function photo_like(int $id, bool $like): bool
{
    $p = db_one('SELECT id, uploader, uploaded_by, liked_at FROM photos WHERE id = ?', [$id]);
    if (!$p) {
        return false;
    }
    db_query('UPDATE photos SET liked_at = ? WHERE id = ?', [$like ? db_datetime(now()) : null, $id]);
    if ($like && $p['liked_at'] === null) {
        $userId = $p['uploaded_by'] ? (int) $p['uploaded_by'] : null;
        if (!$userId && $p['uploader']) {
            foreach (db_all('SELECT id, name FROM family_users WHERE active = 1') as $u) {
                if (text_fold(family_folder_name($u['name'])) === text_fold((string) $p['uploader'])) {
                    $userId = (int) $u['id'];
                    break;
                }
            }
        }
        if ($userId) {
            push_to_user($userId, ['title' => mom_name() . ' ❤ tvoje fotka', 'body' => 'Mámě se líbí fotka, kterou jsi poslal(a).',
                'url' => '/rodina/#photos', 'tag' => 'like-' . $id]);
        }
    }
    return true;
}
