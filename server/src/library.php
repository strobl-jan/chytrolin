<?php
/**
 * Naše videa z OneDrivu (RCLONE_VIDEO_REMOTE). Na serveru se nic neukládá: tablet hraje video přímo
 * z OneDrivu (server mu jen dá dočasný odkaz, viz api/library_file.php).
 * Tablet (Android WebView) spolehlivě přehraje jen MP4 s H.264 a zvukem AAC. Video v jiném formátu
 * (MKV, dabing AC3/DTS, HEVC…) cron jednou převede a MP4 nahraje zpět na OneDrive do podsložky
 * LIBRARY_CONVERTED_DIR – na serveru je jen dočasně během převodu. Formát se zjišťuje ffprobe přímo
 * z odkazu (přečte jen kousek souboru).
 */
declare(strict_types=1);

const LIBRARY_EXTENSIONS = ['mp4', 'm4v', 'mkv', 'avi', 'mov', 'webm', 'mpg', 'mpeg', 'ts', 'wmv', 'flv', '3gp'];
const LIBRARY_MAX_ATTEMPTS = 3;
const LIBRARY_MAX_HEIGHT = 720;   // tablet má 800 px na výšku, víc je zbytečná velikost
const LIBRARY_CONVERTED_DIR = '_prevedeno_pro_tablet';

/** Dočasná složka pro převod (po převodu prázdná). */
function library_tmp_dir(): string
{
    return storage_path('library/tmp');
}

/** Složka s videi na OneDrivu, např. 'onedrive:Maminka_tablet/Videa'. */
function library_remote(): string { return rclone_remote_for('RCLONE_VIDEO_REMOTE'); }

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

/** ffprobe souboru nebo URL. */
function library_probe(string $input): array
{
    [$code, $json] = library_exec(escapeshellarg(ffprobe_bin()) . ' -v error -rw_timeout 30000000 -print_format json -show_streams -show_format '
        . escapeshellarg($input), false);
    $probe = json_decode($json, true);
    if ($code !== 0 || !is_array($probe)) {
        throw new RuntimeException('ffprobe soubor nepřečetl (není to video, je poškozené, nebo nejde stáhnout).');
    }
    return $probe;
}

/**
 * Rozbor ffprobe: obraz, nejlepší zvuková stopa (česká má přednost), délka a jestli tablet soubor
 * přehraje tak, jak je (MP4 + H.264 8 bit do 1080p + AAC stereo jako první zvuková stopa).
 */
function library_analyze(array $probe): array
{
    $video = $audio = $firstAudio = null;
    $audioScore = -1;
    foreach ($probe['streams'] ?? [] as $s) {
        if (($s['codec_type'] ?? '') === 'video' && !$video && empty($s['disposition']['attached_pic'])) {
            $video = $s;
        }
        if (($s['codec_type'] ?? '') === 'audio') {
            $firstAudio ??= $s;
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
    $copyVideo = ($video['codec_name'] ?? '') === 'h264'
        && in_array($video['pix_fmt'] ?? '', ['yuv420p', 'yuvj420p'], true)
        && (int) ($video['height'] ?? 9999) <= 1080;
    $audioOk = !$audio || (($audio['codec_name'] ?? '') === 'aac' && (int) ($audio['channels'] ?? 9) <= 2);
    $isMp4 = str_contains((string) ($probe['format']['format_name'] ?? ''), 'mp4');
    return [
        'video' => $video,
        'audio' => $audio,
        'duration' => (int) round((float) ($probe['format']['duration'] ?? $video['duration'] ?? 0)),
        'copy_video' => $copyVideo,
        'audio_ok' => $audioOk,
        'direct' => $isMp4 && $copyVideo && $audioOk && (!$audio || $audio['index'] === $firstAudio['index']),
    ];
}

/**
 * Převede video pro tablet (podle library_analyze). Obraz H.264 (8 bit, do 1080p) se jen zkopíruje,
 * jinak se překóduje na H.264 720p. Zvuk: vybraná stopa, AAC stereo se kopíruje, jinak AAC stereo.
 */
function library_convert(string $src, string $dest, array $a): void
{
    $video = $a['video'];
    $audio = $a['audio'];
    if ($a['copy_video']) {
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
        $aArgs = $a['audio_ok'] ? '-c:a copy' : '-c:a aac -b:a 160k -ac 2';
    }
    $cmd = 'nice -n 19 ' . escapeshellarg(ffmpeg_bin()) . ' -nostdin -hide_banner -loglevel error -y -i ' . escapeshellarg($src)
        . " $map -sn -dn -map_metadata -1 $vArgs $aArgs -movflags +faststart -f mp4 " . escapeshellarg($dest);
    [$code, $out] = library_exec($cmd);
    if ($code !== 0 || !is_file($dest) || filesize($dest) < 1024) {
        @unlink($dest);
        throw new RuntimeException('Převod selhal: ' . mb_substr($out, -300));
    }
}

/** Kam na OneDrive patří převedená verze (název obsahuje otisk verze originálu). */
function library_converted_path(string $sourcePath, string $rev): string
{
    return LIBRARY_CONVERTED_DIR . '/' . preg_replace('/\.[^.\/]+$/', '', $sourcePath) . '.' . substr(md5($rev), 0, 8) . '.mp4';
}

/** Smaže převedenou verzi z OneDrivu (a pak prázdné složky po ní). */
function library_delete_remote(string $rel, callable $log, array &$convertedOnDrive = []): void
{
    unset($convertedOnDrive[$rel]);
    [$code, $out] = rclone_exec(rclone_cmd('deletefile ' . escapeshellarg(rclone_join(library_remote(), $rel))));
    $log($code === 0 ? "Smazána převedená verze: $rel" : "Nepodařilo se smazat $rel: " . mb_substr($out, -200));
    rclone_exec(rclone_cmd('rmdirs --leave-root ' . escapeshellarg(rclone_join(library_remote(), LIBRARY_CONVERTED_DIR))));
}

/** Videa, která už na OneDrivu nejsou, smaže ze seznamu (i s jejich převedenou verzí). */
function library_remove_missing(array $seen, callable $log, array &$convertedOnDrive): int
{
    $n = 0;
    foreach (db_all('SELECT * FROM library_videos') as $r) {
        if (!isset($seen[$r['source_id']])) {
            if ($r['converted'] && $r['play_path']) {
                library_delete_remote((string) $r['play_path'], $log, $convertedOnDrive);
            }
            db_query('DELETE FROM library_videos WHERE id = ?', [$r['id']]);
            $n++;
            $log('Smazáno (už není na OneDrivu): ' . $r['title']);
        }
    }
    return $n;
}

/** Zapíše zdroj (nový / změněný) do tabulky. */
function library_upsert(string $sourceId, string $rev, string $name, ?int $size): void
{
    $row = db_one('SELECT id, source_rev FROM library_videos WHERE source_id = ?', [$sourceId]);
    if (!$row) {
        db_query("INSERT INTO library_videos (source, source_id, source_rev, source_name, source_size, title, status, created_at)
                  VALUES ('onedrive', ?, ?, ?, ?, ?, 'pending', ?)",
            [$sourceId, $rev, mb_substr($name, 0, 255), $size, library_title($name), db_datetime(now())]);
    } elseif ($row['source_rev'] !== $rev) {
        db_query("UPDATE library_videos SET source_rev = ?, source_name = ?, source_size = ?, status = 'pending', attempts = 0, error = NULL
                  WHERE id = ?", [$rev, mb_substr($name, 0, 255), $size, $row['id']]);
    }
}

/**
 * Synchronizace: načte seznam z OneDrivu a připraví čekající videa (zjistí formát, případně převede
 * a nahraje zpět). Běží z cronu (převod trvá dlouho), z adminu jen jako kontrola seznamu ($convert = false).
 */
function library_sync(bool $convert = true, ?callable $log = null): array
{
    $log ??= static fn (string $m) => null;
    $sum = ['found' => 0, 'converted' => 0, 'removed' => 0, 'errors' => []];
    $remote = library_remote();
    if ($remote === '') {
        return $sum;
    }
    media_cleanup_legacy();

    $files = rclone_list($remote, LIBRARY_EXTENSIONS);
    $seen = [];
    $convertedOnDrive = [];
    foreach ($files as $f) {
        $path = (string) $f['Path'];
        if (str_starts_with($path, LIBRARY_CONVERTED_DIR . '/')) {
            $convertedOnDrive[$path] = true;
            continue;
        }
        if (mb_strlen($path) > 190) {
            $log('Přeskočeno (příliš dlouhá cesta): ' . $path);
            continue;
        }
        $seen[$path] = true;
        library_upsert($path, rclone_rev($f), (string) $f['Name'], isset($f['Size']) ? (int) $f['Size'] : null);
    }
    $sum['found'] = count($seen);
    $sum['removed'] = library_remove_missing($seen, $log, $convertedOnDrive);

    if (!$convert) {
        return $sum;
    }
    if (!library_tools_ok()) {
        throw new RuntimeException('Na serveru chybí ffmpeg (sudo apt install ffmpeg).');
    }

    $todo = db_all("SELECT * FROM library_videos WHERE status = 'pending' OR (status = 'error' AND attempts < ?) ORDER BY id", [LIBRARY_MAX_ATTEMPTS]);
    foreach ($todo as $r) {
        $log('Zpracovávám: ' . $r['source_name']);
        db_query('UPDATE library_videos SET attempts = attempts + 1 WHERE id = ?', [$r['id']]);
        $tmpSrc = $tmpOut = null;
        try {
            $url = od_download_url($remote, (string) $r['source_id']);
            if (!$url) {
                throw new RuntimeException('Soubor na OneDrivu není.');
            }
            $a = library_analyze(library_probe($url));
            $old = $r['converted'] && $r['play_path'] ? (string) $r['play_path'] : null;

            if ($a['direct']) {
                $play = (string) $r['source_id'];
                $converted = 0;
                $log('  formát je pro tablet v pořádku – hraje se přímo');
            } else {
                $play = library_converted_path((string) $r['source_id'], (string) $r['source_rev']);
                $converted = 1;
                if (isset($convertedOnDrive[$play])) {
                    $log('  převedená verze už na OneDrivu je');
                } else {
                    $need = (int) ($r['source_size'] ?? 0) * 2 + 500_000_000;
                    $free = @disk_free_space(storage_path());
                    if ($free !== false && $free < $need) {
                        throw new RuntimeException(sprintf('Málo místa na disku serveru pro dočasný převod (volno %.1f GB, potřeba asi %.1f GB).', $free / 1e9, $need / 1e9));
                    }
                    $tmpSrc = library_tmp_dir() . '/' . $r['id'] . '.src';
                    $tmpOut = library_tmp_dir() . '/' . $r['id'] . '.mp4';
                    $log('  stahuji originál (dočasně)…');
                    rclone_download($remote, (string) $r['source_id'], $tmpSrc);
                    $log('  převádím…');
                    library_convert($tmpSrc, $tmpOut, $a);
                    @unlink($tmpSrc);
                    $log('  nahrávám převedenou verzi na OneDrive…');
                    [$code, $out] = rclone_exec(rclone_cmd('copyto --retries 2 ' . escapeshellarg($tmpOut) . ' ' . escapeshellarg(rclone_join($remote, $play))));
                    if ($code !== 0) {
                        throw new RuntimeException('Nahrání na OneDrive selhalo' . (preg_match('/accessDenied|403|denied/i', $out)
                            ? ' – přihlášení rclone nemá právo zápisu (docs/DEPLOY.md krok 7)' : '') . ': ' . mb_substr($out, -300));
                    }
                    $convertedOnDrive[$play] = true;
                    $sum['converted']++;
                }
            }
            db_query("UPDATE library_videos SET status = 'ready', error = NULL, play_path = ?, converted = ?, duration_s = ? WHERE id = ?",
                [$play, $converted, $a['duration'], $r['id']]);
            if ($old && $old !== $play) {
                library_delete_remote($old, $log, $convertedOnDrive); // převod starší verze (soubor se mezitím změnil)
            }
            $log('  hotovo: ' . $r['title']);
        } catch (Throwable $e) {
            db_query("UPDATE library_videos SET status = 'error', error = ? WHERE id = ?", [mb_substr($e->getMessage(), 0, 500), $r['id']]);
            $sum['errors'][] = $r['source_name'] . ': ' . $e->getMessage();
            app_log('warning', 'Video ' . $r['source_name'] . ': ' . $e->getMessage());
            $log('  CHYBA: ' . $e->getMessage());
        } finally {
            foreach ([$tmpSrc, $tmpOut] as $t) {
                if ($t) {
                    @unlink($t);
                }
            }
        }
    }

    // Převedené verze, ke kterým už žádný originál nepatří
    $used = array_flip(array_column(db_all('SELECT play_path FROM library_videos WHERE converted = 1 AND play_path IS NOT NULL'), 'play_path'));
    foreach (array_keys($convertedOnDrive) as $p) {
        if (!isset($used[$p])) {
            library_delete_remote($p, $log, $convertedOnDrive);
        }
    }
    return $sum;
}

/** Dočasný odkaz na video pro přehrávač, nebo null. */
function library_play_url(array $row): ?string
{
    return $row['play_path'] ? od_download_url(library_remote(), (string) $row['play_path']) : null;
}

/** Odkaz na náhled videa (vyrábí ho OneDrive), nebo null. */
function library_thumb_url(array $row): ?string
{
    return $row['play_path'] ? od_thumb_url(library_remote(), (string) $row['play_path'], 'c480x300') : null;
}
