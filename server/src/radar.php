<?php
/**
 * Meteoradar ČHMÚ (opendata.chmi.cz, ověřeno 12/2026 – „Popis radarových dat ČHMÚ“ v1.3):
 *  - MAX_Z_mask PNG každých 5 min: …/composite/maxz/png_masked/pacz2gmaps3.z_max3d.YYYYMMDD.HHMM.0.png (čas UTC)
 *  - předpověď (fct_maxz) zatím nepoužíváme: její PNG nejsou průhledné ani ve stejném výřezu (hlavička, legenda) – ověřeno 12/2026
 *  - projekce EPSG:3857 (webové mapy), celý obrázek: z. d. 11,267°–20,770°, z. š. 48,047°–52,167°, 680×460 px
 *  - barevná stupnice: …/radar/scl/scl-dbz-mmh.png
 * Podkladová mapa: dlaždice OpenStreetMap (© přispěvatelé OpenStreetMap; CARTO od 12/2026 chce API klíč) se jednou
 * složí do jednoho obrázku se stejnou projekcí a výřezem, ztlumí do šeda a uloží natrvalo (žádné opakované stahování,
 * v souladu s pravidly OSM tile serveru). Tablet nic odjinud nestahuje – vše jde přes náš server.
 */
declare(strict_types=1);

const RADAR_BASE = 'https://opendata.chmi.cz/meteorology/weather/radar/composite';
const RADAR_BOUNDS = ['west' => 11.267, 'east' => 20.770, 'south' => 48.047, 'north' => 52.167];
const RADAR_PAST_FRAMES = 12;      // 1 hodina po 5 minutách
const RADAR_TTL = 240;             // seznam snímků obnovit po 4 minutách
const RADAR_BASEMAP_ZOOM = 8;

function radar_dir(): string
{
    return storage_path('cache/radar');
}

function radar_http(string $url, int $timeout = 15): ?string
{
    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_CONNECTTIMEOUT => 6,
        CURLOPT_TIMEOUT        => $timeout,
        CURLOPT_USERAGENT      => 'Chytrolin/1.0 (domaci tablet)',
    ]);
    $body = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    curl_close($ch);
    return ($body !== false && $status === 200) ? (string) $body : null;
}

/** Názvy souborů z výpisu adresáře (Apache index). */
function radar_list(string $path, string $suffix): array
{
    $html = radar_http(RADAR_BASE . '/' . $path . '/');
    if ($html === null) {
        return [];
    }
    preg_match_all('/href="(pacz2gmaps3\.[^"]+' . preg_quote($suffix, '/') . ')"/', $html, $m);
    $files = array_unique($m[1]);
    sort($files);
    return $files;
}

/** UTC čas z názvu souboru → unix timestamp. */
function radar_file_time(string $name): ?int
{
    if (!preg_match('/\.(\d{8})\.(\d{4})\./', $name, $m)) {
        return null;
    }
    $dt = DateTimeImmutable::createFromFormat('YmdHi', $m[1] . $m[2], new DateTimeZone('UTC'));
    return $dt ? $dt->getTimestamp() : null;
}

/**
 * Snímky pro tablet: poslední hodina po 5 minutách. Stáhne chybějící PNG do cache.
 * Vrací ['frames' => [['t' => ts, 'url' => …, 'forecast' => bool], …], 'bounds', 'updated', 'stale'].
 */
function radar_frames(): array
{
    $dir = radar_dir();
    @mkdir($dir, 0775, true);
    $indexFile = "$dir/index.json";
    $index = is_file($indexFile) ? json_decode((string) file_get_contents($indexFile), true) : null;
    if ($index && time() - (int) $index['checked'] < RADAR_TTL) {
        return $index['data'];
    }
    $lock = fopen("$dir/.lock", 'c');
    if ($lock && !flock($lock, LOCK_EX | LOCK_NB)) {
        return $index['data'] ?? ['frames' => [], 'bounds' => RADAR_BOUNDS, 'stale' => true];
    }

    try {
        $frames = [];
        $files = array_slice(radar_list('maxz/png_masked', '.0.png'), -RADAR_PAST_FRAMES);
        foreach ($files as $f) {
            $local = "$dir/" . basename($f);
            if (!is_file($local) && ($png = radar_http(RADAR_BASE . '/maxz/png_masked/' . $f)) !== null) {
                file_put_contents($local, radar_clean_png($png));
            }
            if (is_file($local) && ($t = radar_file_time($f))) {
                $frames[] = ['t' => $t, 'file' => basename($f), 'forecast' => false];
            }
        }

        // Úklid starých snímků (nad 3 hodiny) a dřívější rozbalené předpovědi
        foreach (glob("$dir/fct-*") ?: [] as $old) {
            radar_rmtree($old);
        }
        foreach (glob("$dir/pacz2gmaps3.*") ?: [] as $old) {
            if (filemtime($old) < time() - 3 * 3600) {
                @unlink($old);
            }
        }

        $data = [
            'frames' => array_map(static fn ($f) => [
                't' => $f['t'],
                'time' => date('G:i', $f['t']),
                'url' => '/api/radar_img.php?f=' . rawurlencode($f['file']),
                'forecast' => $f['forecast'],
            ], $frames),
            'bounds' => RADAR_BOUNDS,
            'updated' => date('c'),
            'stale' => !$frames,
            // podíl plochy Česka, kde radar v posledním měření vidí srážky (0–1)
            'rain_cz' => $frames ? radar_rain_share("$dir/" . end($frames)['file']) : null,
        ];
        if ($frames || !$index) {
            file_put_contents($indexFile, json_encode(['checked' => time(), 'data' => $data]), LOCK_EX);
        }
        return $frames ? $data : ($index['data'] ?? $data);
    } catch (Throwable $e) {
        app_log('warning', 'Radar: ' . $e->getMessage());
        return $index['data'] ?? ['frames' => [], 'bounds' => RADAR_BOUNDS, 'stale' => true];
    } finally {
        if ($lock) {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }
}

/**
 * Snímek má v sobě i hlavičku s textem, rámečky legendy (černá) a šedou mimo dosah radaru.
 * Všechny neutrální barvy palety (R = G = B) zprůhledníme – zůstanou jen barevné srážky.
 */
function radar_clean_png(string $png): string
{
    if (!function_exists('imagecreatefromstring') || !($img = @imagecreatefromstring($png)) || imageistruecolor($img)) {
        return $png;
    }
    for ($i = 0, $n = imagecolorstotal($img); $i < $n; $i++) {
        $c = imagecolorsforindex($img, $i);
        if ($c['red'] === $c['green'] && $c['green'] === $c['blue']) {
            imagecolorset($img, $i, $c['red'], $c['green'], $c['blue'], 127);
        }
    }
    imagesavealpha($img, true);
    ob_start();
    imagepng($img, null, 6);
    imagedestroy($img);
    return (string) ob_get_clean();
}

/** Výřez Česka na mapě radaru (pro přiblížení a pro zjištění, jestli někde prší). */
const RADAR_CZ = ['west' => 12.05, 'east' => 18.90, 'south' => 48.52, 'north' => 51.08];

/** Kolik procent plochy Česka (obdélník) má na snímku nějaké srážky. */
function radar_rain_share(string $file): ?float
{
    if (!function_exists('imagecreatefrompng') || !($img = @imagecreatefrompng($file))) {
        return null;
    }
    $w = imagesx($img);
    $h = imagesy($img);
    $b = RADAR_BOUNDS;
    $c = RADAR_CZ;
    $fx = static fn ($lon) => ($lon - $b['west']) / ($b['east'] - $b['west']) * $w;
    $fy = static fn ($lat) => (merc_y($lat, 0) - merc_y($b['north'], 0)) / (merc_y($b['south'], 0) - merc_y($b['north'], 0)) * $h;
    [$x0, $x1, $y0, $y1] = [(int) $fx($c['west']), (int) $fx($c['east']), (int) $fy($c['north']), (int) $fy($c['south'])];
    $rain = 0;
    $all = 0;
    for ($y = $y0; $y < $y1; $y += 2) {
        for ($x = $x0; $x < $x1; $x += 2) {
            $all++;
            $a = imagecolorsforindex($img, imagecolorat($img, $x, $y))['alpha'];
            if ($a < 100) {
                $rain++;
            }
        }
    }
    imagedestroy($img);
    return $all ? round($rain / $all, 4) : null;
}

/** Smaže složku i s podsložkami (zbytky dřívějších předpovědí). */
function radar_rmtree(string $path): void
{
    foreach (glob("$path/*") ?: [] as $item) {
        is_dir($item) ? radar_rmtree($item) : @unlink($item);
    }
    @rmdir($path);
}

// ---------------------------------------------------------------- podkladová mapa

function merc_x(float $lon, int $z): float
{
    return ($lon + 180) / 360 * 256 * (1 << $z);
}

function merc_y(float $lat, int $z): float
{
    $s = sin(deg2rad($lat));
    return (0.5 - log((1 + $s) / (1 - $s)) / (4 * M_PI)) * 256 * (1 << $z);
}

/**
 * Podkladová mapa ve výřezu radaru (light/dark). Složí se jednou z dlaždic CARTO a uloží.
 * Vrací cestu k PNG, nebo null.
 */
function radar_basemap(string $variant = 'light'): ?string
{
    $variant = $variant === 'dark' ? 'dark' : 'light';
    $file = radar_dir() . "/basemap-$variant.png";
    if (is_file($file)) {
        return $file;
    }
    if (!function_exists('imagecreatetruecolor')) {
        return null;
    }
    @mkdir(radar_dir(), 0775, true);
    $z = RADAR_BASEMAP_ZOOM;
    $b = RADAR_BOUNDS;
    $x0 = merc_x($b['west'], $z);
    $x1 = merc_x($b['east'], $z);
    $y0 = merc_y($b['north'], $z);
    $y1 = merc_y($b['south'], $z);
    $w = (int) round($x1 - $x0);
    $h = (int) round($y1 - $y0);
    $img = imagecreatetruecolor($w, $h);
    imagefill($img, 0, 0, imagecolorallocate($img, $variant === 'dark' ? 30 : 236, $variant === 'dark' ? 34 : 238, $variant === 'dark' ? 38 : 240));
    for ($tx = (int) floor($x0 / 256); $tx <= (int) floor($x1 / 256); $tx++) {
        for ($ty = (int) floor($y0 / 256); $ty <= (int) floor($y1 / 256); $ty++) {
            $png = radar_http("https://tile.openstreetmap.org/$z/$tx/$ty.png", 20);
            $tile = $png ? @imagecreatefromstring($png) : false;
            if ($tile) {
                imagecopy($img, $tile, (int) round($tx * 256 - $x0), (int) round($ty * 256 - $y0), 0, 0, 256, 256);
                imagedestroy($tile);
            }
        }
    }
    // Ztlumit: šedá + světlejší (den), nebo převrácená tmavá (večer) – barevný radar pak dobře vynikne
    imagefilter($img, IMG_FILTER_GRAYSCALE);
    if ($variant === 'dark') {
        imagefilter($img, IMG_FILTER_NEGATE);
        imagefilter($img, IMG_FILTER_BRIGHTNESS, -25);
        imagefilter($img, IMG_FILTER_COLORIZE, 0, 8, 4);
    } else {
        imagefilter($img, IMG_FILTER_BRIGHTNESS, 30);
        imagefilter($img, IMG_FILTER_CONTRAST, 15);
        imagefilter($img, IMG_FILTER_COLORIZE, -6, 0, -4);
    }
    imagepng($img, $file, 6);
    imagedestroy($img);
    return $file;
}
