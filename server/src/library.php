<?php
/**
 * Naše videa: vlastní videa z Google Disku (složka DRIVE_VIDEO_FOLDER_ID), z OneDrivu přes rclone
 * (RCLONE_VIDEO_REMOTE) nebo nahraná přímo na server do storage/video-inbox. Cron je stáhne a ffmpegem
 * převede na MP4 (H.264 + AAC stereo), které tablet (Android WebView) přehraje vždy – MKV, AC3/DTS zvuk
 * ani HEVC spolehlivě nepřehraje. Tablet video dostává jen z našeho serveru (po kouscích přes HTTP Range),
 * nikdy přímo z cloudu.
 */
declare(strict_types=1);

const LIBRARY_EXTENSIONS = ['mp4', 'm4v', 'mkv', 'avi', 'mov', 'webm', 'mpg', 'mpeg', 'ts', 'wmv', 'flv', '3gp'];
const LIBRARY_MAX_ATTEMPTS = 3;
const LIBRARY_MAX_HEIGHT = 720;   // tablet má 800 px na výšku, víc je zbytečné místo na disku

function library_dir(string $sub = ''): string
{
    return storage_path('library' . ($sub !== '' ? '/' . $sub : ''));
}

function library_inbox_dir(): string
{
    return storage_path('video-inbox');
}

function library_file_path(array $row, bool $thumb = false): ?string
{
    if (empty($row['file'])) {
        return null;
    }
    $base = library_dir((string) $row['file']);
    return $thumb ? preg_replace('/\.mp4$/', '.jpg', $base) : $base;
}

function ffmpeg_bin(): string { return (string) config('FFMPEG_BIN', 'ffmpeg'); }
function ffprobe_bin(): string { return (string) config('FFPROBE_BIN', 'ffprobe'); }

/** Je na serveru ffmpeg i ffprobe? */
function library_tools_ok(): bool
{
    static $ok = null;
    if ($ok === null) {
        exec(escapeshellarg(ffmpeg_bin()) . ' -version 2>/dev/null', $o1, $c1);
        exec(escapeshellarg(ffprobe_bin()) . ' -version 2>/dev/null', $o2, $c2);
        $ok = $c1 === 0 && $c2 === 0;
    }
    return $ok;
}

/** Hezčí název z názvu souboru: bez přípony, technických značek a teček. Jan ho může v adminu přepsat. */
function library_title(string $fileName): string
{
    $t = preg_replace('/\.[A-Za-z0-9]{2,4}$/', '', $fileName);
    $t = str_replace(['_', '.'], ' ', $t);
    $t = preg_replace('/\b(CZ\s?dab\w*|dabing|CZ\s?tit\w*|titulky|1080p|720p|576p|480p|2160p|4k|x\s?26[45]|h\s?26[45]|HEVC|AAC|AC3|DTS|WEB-?DL|WEB-?Rip|BluRay|BRRip|DVDRip|HDTV|TVRip)\b/iu', ' ', $t);
    $t = preg_replace('/\b[sS](\d{1,2})[eE](\d{1,3})\b/', 'S$1E$2', $t);
    $t = preg_replace('/\(\s*\)|\[\s*\]/', ' ', $t);
    $t = trim(preg_replace('/\s+/', ' ', $t), " -–");
    return mb_substr($t !== '' ? $t : $fileName, 0, 200);
}

/** Videa pro tablet (hotová, neskrytá), seřazená přirozeně podle názvu (S01E02 před S01E10). */
function library_list(): array
{
    $rows = db_all("SELECT id, title, duration_s, position_s, watched_at FROM library_videos
                    WHERE status = 'ready' AND hidden = 0");
    usort($rows, static fn ($a, $b) => strnatcasecmp($a['title'], $b['title']));
    return array_map(static fn ($r) => [
        'id' => (int) $r['id'],
        'title' => $r['title'],
        'duration' => (int) $r['duration_s'],
        'position' => (int) $r['position_s'],
        'watched' => $r['watched_at'] !== null,
    ], $rows);
}

/** Najde video podle slov z dotazu (pro asistenta). Vrací nejlepší shodu nebo null. */
function library_find(string $query): ?array
{
    $words = array_filter(preg_split('/\s+/', text_fold($query)), static fn ($w) => mb_strlen($w) >= 3);
    if (!$words) {
        return null;
    }
    $best = null;
    $bestScore = 0;
    foreach (library_list() as $v) {
        $title = text_fold($v['title']);
        $score = 0;
        foreach ($words as $w) {
            if (str_contains($title, $w)) {
                $score++;
            }
        }
        // Při shodě (víc dílů seriálu) přednost: rozkoukaný díl, pak první neviděný, jinak první
        $rank = static fn (array $x) => $x['position'] > 0 ? 2 : (!$x['watched'] ? 1 : 0);
        if ($score > $bestScore || ($score === $bestScore && $score > 0 && $rank($v) > $rank($best))) {
            [$best, $bestScore] = [$v, $score];
        }
    }
    // aspoň polovina slov z dotazu musí v názvu být
    return $best && $bestScore >= max(1, (int) ceil(count($words) / 2)) ? $best : null;
}

/** Spustí příkaz, vrací [exit kód, stdout]. Chybový výstup (stderr) jen u $withErrors (zkrácený na konec). */
function library_exec(string $cmd, bool $withErrors = true): array
{
    exec($cmd . ($withErrors ? ' 2>&1' : ' 2>/dev/null'), $out, $code);
    $text = trim(implode("\n", $out));
    return [$code, $withErrors ? mb_substr($text, -1500) : $text];
}

/**
 * Převede video pro tablet. Vrací délku v sekundách.
 * Video H.264 (8 bit, do 1080p) se jen zkopíruje, jinak se překóduje na H.264 720p.
 * Zvuk: přednostně česká stopa; AAC stereo se kopíruje, jinak se převede na AAC stereo.
 */
function library_convert(string $src, string $dest): int
{
    [$code, $json] = library_exec(escapeshellarg(ffprobe_bin()) . ' -v error -print_format json -show_streams -show_format ' . escapeshellarg($src), false);
    $probe = json_decode($json, true);
    if ($code !== 0 || !is_array($probe)) {
        throw new RuntimeException('ffprobe soubor nepřečetl (není to video, nebo je poškozené).');
    }
    $video = $audio = null;
    $audioScore = -1;
    foreach ($probe['streams'] ?? [] as $s) {
        if (($s['codec_type'] ?? '') === 'video' && !$video && empty($s['disposition']['attached_pic'])) {
            $video = $s;
        }
        if (($s['codec_type'] ?? '') === 'audio') {
            $lang = strtolower((string) ($s['tags']['language'] ?? ''));
            $score = in_array($lang, ['cze', 'ces', 'cs'], true) ? 2 : (!empty($s['disposition']['default']) ? 1 : 0);
            if ($score > $audioScore) {
                [$audio, $audioScore] = [$s, $score];
            }
        }
    }
    if (!$video) {
        throw new RuntimeException('V souboru není obraz.');
    }
    $duration = (int) round((float) ($probe['format']['duration'] ?? $video['duration'] ?? 0));

    $copyVideo = ($video['codec_name'] ?? '') === 'h264'
        && in_array($video['pix_fmt'] ?? '', ['yuv420p', 'yuvj420p'], true)
        && (int) ($video['height'] ?? 9999) <= 1080;
    if ($copyVideo) {
        $vArgs = '-c:v copy';
    } else {
        $filters = [];
        if (in_array($video['field_order'] ?? 'progressive', ['tt', 'bb', 'tb', 'bt'], true)) {
            $filters[] = 'yadif'; // prokládaný obraz ze starých TV nahrávek
        }
        $filters[] = "scale=-2:'min(" . LIBRARY_MAX_HEIGHT . ",ih)'";
        $vArgs = '-c:v libx264 -preset veryfast -crf 23 -pix_fmt yuv420p -vf ' . escapeshellarg(implode(',', $filters));
    }
    $map = '-map 0:' . (int) $video['index'];
    $aArgs = '';
    if ($audio) {
        $map .= ' -map 0:' . (int) $audio['index'];
        $aArgs = ($audio['codec_name'] ?? '') === 'aac' && (int) ($audio['channels'] ?? 9) <= 2
            ? '-c:a copy' : '-c:a aac -b:a 160k -ac 2';
    }

    $tmp = $dest . '.part.mp4';
    $cmd = 'nice -n 19 ' . escapeshellarg(ffmpeg_bin()) . ' -nostdin -hide_banner -loglevel error -y -i ' . escapeshellarg($src)
        . " $map -sn -dn -map_metadata -1 $vArgs $aArgs -movflags +faststart " . escapeshellarg($tmp);
    [$code, $out] = library_exec($cmd);
    if ($code !== 0 || !is_file($tmp) || filesize($tmp) < 1024) {
        @unlink($tmp);
        throw new RuntimeException('Převod selhal: ' . mb_substr($out, -300));
    }
    rename($tmp, $dest);

    // Náhled: snímek kousek od začátku (úvodní titulky bývají černé)
    $at = $duration > 0 ? min(120, max(1, (int) ($duration * 0.1))) : 1;
    $thumb = preg_replace('/\.mp4$/', '.jpg', $dest);
    library_exec(escapeshellarg(ffmpeg_bin()) . " -nostdin -hide_banner -loglevel error -y -ss $at -i " . escapeshellarg($dest)
        . " -frames:v 1 -vf scale=480:-2 -q:v 4 " . escapeshellarg($thumb));
    return $duration;
}

/** Smaže soubory videa (MP4 i náhled). */
function library_delete_files(array $row): void
{
    if ($p = library_file_path($row)) {
        @unlink($p);
        @unlink((string) library_file_path($row, true));
    }
}

/**
 * rclone (https://rclone.org) – zdroj videí z OneDrivu nebo jiného úložiště, které rclone umí.
 * RCLONE_VIDEO_REMOTE = např. 'onedrive:maminka/videa', RCLONE_CONFIG = soubor s přihlášením (mimo git a public/).
 */
function rclone_remote(): string { return trim((string) config('RCLONE_VIDEO_REMOTE', '')); }

function rclone_cmd(string $args): string
{
    $conf = (string) config('RCLONE_CONFIG', '');
    return escapeshellarg((string) config('RCLONE_BIN', 'rclone'))
        . ($conf !== '' ? ' --config ' . escapeshellarg($conf) : '')
        . ' --contimeout 30s --low-level-retries 3 ' . $args;
}

/** Cesta k souboru na vzdáleném úložišti („onedrive:maminka/videa“ + „díl.mkv“). */
function rclone_path(string $rel): string
{
    $remote = rclone_remote();
    return str_ends_with($remote, ':') || str_ends_with($remote, '/') ? $remote . $rel : $remote . '/' . $rel;
}

/** Videa ve vzdálené složce (i v podsložkách). */
function rclone_list_videos(): array
{
    [$code, $json] = library_exec(rclone_cmd('lsjson -R --files-only --no-mimetype ' . escapeshellarg(rclone_remote())), false);
    $items = json_decode($json, true);
    if ($code !== 0 || !is_array($items)) {
        throw new RuntimeException('rclone nevypsal složku ' . rclone_remote() . ' (zkontrolujte RCLONE_CONFIG a přihlášení: rclone lsd).');
    }
    return array_values(array_filter($items, static fn ($i) =>
        in_array(strtolower(pathinfo((string) ($i['Name'] ?? ''), PATHINFO_EXTENSION)), LIBRARY_EXTENSIONS, true)));
}

function rclone_download(string $rel, string $dest): void
{
    [$code, $out] = library_exec(rclone_cmd('copyto --retries 2 ' . escapeshellarg(rclone_path($rel)) . ' ' . escapeshellarg($dest)));
    if ($code !== 0 || !is_file($dest)) {
        @unlink($dest);
        throw new RuntimeException('Stažení přes rclone selhalo: ' . mb_substr($out, -300));
    }
}

/** Videa, která už ve zdroji nejsou, smaže i u nás. */
function library_remove_missing(string $source, array $seen, callable $log, string $where): int
{
    $n = 0;
    foreach (db_all('SELECT * FROM library_videos WHERE source = ?', [$source]) as $r) {
        if (!isset($seen[$r['source_id']])) {
            library_delete_files($r);
            db_query('DELETE FROM library_videos WHERE id = ?', [$r['id']]);
            $n++;
            $log("Smazáno (už není $where): " . $r['title']);
        }
    }
    return $n;
}

/** Zapíše zdroj (nový / změněný) do tabulky. */
function library_upsert(string $source, string $sourceId, string $rev, string $name, ?int $size): void
{
    $row = db_one('SELECT id, source_rev, status FROM library_videos WHERE source = ? AND source_id = ?', [$source, $sourceId]);
    if (!$row) {
        db_query("INSERT INTO library_videos (source, source_id, source_rev, source_name, source_size, title, status, created_at)
                  VALUES (?, ?, ?, ?, ?, ?, 'pending', ?)",
            [$source, $sourceId, $rev, mb_substr($name, 0, 255), $size, library_title($name), db_datetime(now())]);
    } elseif ($row['source_rev'] !== $rev) {
        db_query("UPDATE library_videos SET source_rev = ?, source_name = ?, source_size = ?, status = 'pending', attempts = 0, error = NULL
                  WHERE id = ?", [$rev, mb_substr($name, 0, 255), $size, $row['id']]);
    }
}

/**
 * Synchronizace: najde nová videa (Disk, OneDrive, inbox), převede čekající. Běží z cronu (může trvat dlouho)
 * nebo z adminu jen jako kontrola seznamu ($convert = false).
 * $log = funkce pro průběžný výpis (cron).
 */
function library_sync(bool $convert = true, ?callable $log = null): array
{
    $log ??= static fn (string $m) => null;
    $sum = ['found' => 0, 'converted' => 0, 'removed' => 0, 'errors' => []];

    // Výpadek jednoho zdroje nesmí zastavit ostatní (ani převod už nalezených videí)
    $source = static function (string $label, callable $fn) use (&$sum, $log): void {
        try {
            $fn();
        } catch (Throwable $e) {
            $sum['errors'][] = "$label: " . $e->getMessage();
            $log("CHYBA ($label): " . $e->getMessage());
        }
    };

    // 1) Google Disk
    $folder = trim((string) config('DRIVE_VIDEO_FOLDER_ID', ''));
    if ($folder !== '') {
        $source('Google Disk', static function () use ($folder, &$sum, $log): void {
            $files = drive_list($folder, "mimeType contains 'video/'", 'id,name,mimeType,md5Checksum,size,modifiedTime');
            $seen = [];
            foreach ($files as $f) {
                $seen[$f['id']] = true;
                library_upsert('drive', $f['id'], (string) ($f['md5Checksum'] ?? $f['modifiedTime'] ?? ''), $f['name'], isset($f['size']) ? (int) $f['size'] : null);
            }
            $sum['found'] += count($files);
            $sum['removed'] += library_remove_missing('drive', $seen, $log, 'na Disku');
        });
    }

    // 1b) OneDrive (nebo jiné úložiště) přes rclone
    if (rclone_remote() !== '') {
        $source('OneDrive', static function () use (&$sum, $log): void {
            $files = rclone_list_videos();
            $seen = [];
            foreach ($files as $f) {
                $path = (string) $f['Path'];
                if (mb_strlen($path) > 190) {
                    $log('Přeskočeno (příliš dlouhá cesta): ' . $path);
                    continue;
                }
                $seen[$path] = true;
                library_upsert('rclone', $path, ($f['Size'] ?? '') . '-' . ($f['ModTime'] ?? ''), (string) $f['Name'], isset($f['Size']) ? (int) $f['Size'] : null);
            }
            $sum['found'] += count($seen);
            $sum['removed'] += library_remove_missing('rclone', $seen, $log, 'na OneDrivu');
        });
    }

    // 2) Složka storage/video-inbox na serveru (soubory nahrané přes scp/SFTP)
    $inbox = library_inbox_dir();
    foreach (scandir($inbox) ?: [] as $name) {
        $path = "$inbox/$name";
        $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        if ($name[0] === '.' || !is_file($path) || !in_array($ext, LIBRARY_EXTENSIONS, true)) {
            continue;
        }
        if (time() - (int) filemtime($path) < 120) {
            continue; // soubor se možná ještě nahrává
        }
        library_upsert('inbox', mb_substr($name, 0, 190), filesize($path) . '-' . filemtime($path), $name, (int) filesize($path));
        $sum['found']++;
    }

    if (!$convert) {
        return $sum;
    }
    if (!library_tools_ok()) {
        throw new RuntimeException('Na serveru chybí ffmpeg (sudo apt install ffmpeg).');
    }

    // 3) Převod čekajících (a chybných, dokud nevyčerpají pokusy)
    $todo = db_all("SELECT * FROM library_videos WHERE status = 'pending' OR (status = 'error' AND attempts < ?) ORDER BY id", [LIBRARY_MAX_ATTEMPTS]);
    foreach ($todo as $r) {
        $log('Převádím: ' . $r['source_name']);
        db_query('UPDATE library_videos SET attempts = attempts + 1 WHERE id = ?', [$r['id']]);
        $tmpSrc = null;
        try {
            $need = (int) ($r['source_size'] ?? 0) * 2 + 500_000_000;
            $free = @disk_free_space(library_dir());
            if ($free !== false && $free < $need) {
                throw new RuntimeException(sprintf('Málo místa na disku serveru (volno %.1f GB, potřeba asi %.1f GB).', $free / 1e9, $need / 1e9));
            }
            if ($r['source'] === 'drive' || $r['source'] === 'rclone') {
                $tmpSrc = library_dir('tmp/' . $r['id'] . '.src');
                $r['source'] === 'drive' ? drive_download($r['source_id'], $tmpSrc, 0) : rclone_download($r['source_id'], $tmpSrc);
                $src = $tmpSrc;
            } else {
                $src = $inbox . '/' . basename($r['source_id']);
                if (!is_file($src)) {
                    throw new RuntimeException('Soubor už ve složce video-inbox není.');
                }
            }
            $file = $r['id'] . '-' . bin2hex(random_bytes(6)) . '.mp4';
            $duration = library_convert($src, library_dir($file));
            library_delete_files($r); // starší verze (změněný soubor)
            db_query("UPDATE library_videos SET status = 'ready', error = NULL, file = ?, file_size = ?, duration_s = ? WHERE id = ?",
                [$file, filesize(library_dir($file)), $duration, $r['id']]);
            if ($r['source'] === 'inbox') {
                @unlink($src); // originál ze schránky už není potřeba (šetří místo)
            }
            $sum['converted']++;
            $log('  hotovo: ' . $r['title']);
        } catch (Throwable $e) {
            db_query("UPDATE library_videos SET status = 'error', error = ? WHERE id = ?", [mb_substr($e->getMessage(), 0, 500), $r['id']]);
            $sum['errors'][] = $r['source_name'] . ': ' . $e->getMessage();
            app_log('warning', 'Video ' . $r['source_name'] . ': ' . $e->getMessage());
            $log('  CHYBA: ' . $e->getMessage());
        } finally {
            if ($tmpSrc) {
                @unlink($tmpSrc);
            }
        }
    }
    return $sum;
}
