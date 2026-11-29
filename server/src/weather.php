<?php
/**
 * Počasí z Open-Meteo (https://open-meteo.com, data CC BY 4.0).
 *
 * Free API: nekomerční použití, < 10 000 volání denně (ověřeno v podmínkách).
 * S cache 15 minut jde o ~100 volání denně.
 *
 * Používáme timeformat=unixtime: při parametru timezone Open-Meteo ignoruje
 * přechod na letní/zimní čas uvnitř rozsahu, proto časy převádíme sami v PHP.
 */
declare(strict_types=1);

const WEATHER_TTL = 15 * 60;          // čerstvost cache
const WEATHER_RETRY_AFTER = 5 * 60;   // po chybě nezkoušet dřív než za 5 min
const WEATHER_URL = 'https://api.open-meteo.com/v1/forecast';

/** WMO kód → [český text, skupina ikony]. Tabulka podle dokumentace Open-Meteo. */
const WMO_CODES = [
    0  => ['Jasno', 'clear'],
    1  => ['Skoro jasno', 'clear'],
    2  => ['Polojasno', 'partly'],
    3  => ['Zataženo', 'cloudy'],
    45 => ['Mlha', 'fog'],
    48 => ['Mlha s námrazou', 'fog'],
    51 => ['Slabé mrholení', 'drizzle'],
    53 => ['Mrholení', 'drizzle'],
    55 => ['Husté mrholení', 'drizzle'],
    56 => ['Slabé mrznoucí mrholení', 'freezing'],
    57 => ['Husté mrznoucí mrholení', 'freezing'],
    61 => ['Slabý déšť', 'rain'],
    63 => ['Déšť', 'rain'],
    65 => ['Silný déšť', 'rain'],
    66 => ['Slabý mrznoucí déšť', 'freezing'],
    67 => ['Silný mrznoucí déšť', 'freezing'],
    71 => ['Slabé sněžení', 'snow'],
    73 => ['Sněžení', 'snow'],
    75 => ['Silné sněžení', 'snow'],
    77 => ['Sněhová zrna', 'snow'],
    80 => ['Slabé přeháňky', 'showers'],
    81 => ['Přeháňky', 'showers'],
    82 => ['Prudké přeháňky', 'showers'],
    85 => ['Slabé sněhové přeháňky', 'snow'],
    86 => ['Silné sněhové přeháňky', 'snow'],
    95 => ['Bouřka', 'thunder'],
    96 => ['Bouřka s kroupami', 'thunder'],
    97 => ['Silná bouřka', 'thunder'],
    99 => ['Bouřka se silnými kroupami', 'thunder'],
];

/** Text a název ikony (soubor assets/icons/weather/<icon>.svg). */
function weather_describe(?int $code, bool $isDay = true): array
{
    [$text, $group] = WMO_CODES[$code ?? -1] ?? ['Neznámé počasí', 'cloudy'];
    $icon = match ($group) {
        'clear'  => $isDay ? 'sun' : 'moon',
        'partly' => $isDay ? 'partly-day' : 'partly-night',
        default  => $group,
    };
    return ['text' => $text, 'icon' => $icon];
}

function weather_cache_file(): string
{
    $key = sprintf('%.4f,%.4f', (float) setting('LATITUDE'), (float) setting('LONGITUDE'));
    return storage_path('cache/weather-' . substr(md5($key), 0, 8) . '.json');
}

/** Stáhne předpověď z Open-Meteo a převede ji na náš formát. Při chybě výjimka. */
function weather_fetch_remote(): array
{
    $query = http_build_query([
        'latitude'      => setting('LATITUDE'),
        'longitude'     => setting('LONGITUDE'),
        'current'       => 'temperature_2m,apparent_temperature,weather_code,is_day,wind_speed_10m,precipitation',
        'hourly'        => 'temperature_2m,precipitation_probability,weather_code,is_day',
        'daily'         => 'weather_code,temperature_2m_max,temperature_2m_min,precipitation_sum,precipitation_probability_max,sunrise,sunset',
        'timezone'      => config('TIMEZONE', 'Europe/Prague'),
        'timeformat'    => 'unixtime',
        'forecast_days' => 7,
        'forecast_hours' => 24,
    ]);
    $ch = curl_init(WEATHER_URL . '?' . $query);
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 5,
        CURLOPT_TIMEOUT        => 10,
        CURLOPT_USERAGENT      => 'Chytrolin/1.0',
    ]);
    $body = curl_exec($ch);
    $status = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $err = curl_error($ch);
    curl_close($ch);

    if ($body === false) {
        throw new RuntimeException('Open-Meteo nedostupné: ' . $err);
    }
    $json = json_decode((string) $body, true);
    if ($status !== 200 || !is_array($json) || !empty($json['error'])) {
        throw new RuntimeException('Open-Meteo HTTP ' . $status . ': ' . ($json['reason'] ?? substr((string) $body, 0, 200)));
    }
    return weather_normalize($json);
}

function weather_normalize(array $j): array
{
    $round = static fn ($v) => $v === null ? null : (int) round((float) $v);

    $c = $j['current'] ?? [];
    $current = [
        'temp'   => $round($c['temperature_2m'] ?? null),
        'feels'  => $round($c['apparent_temperature'] ?? null),
        'wind'   => $round($c['wind_speed_10m'] ?? null),
        'precip' => isset($c['precipitation']) ? (float) $c['precipitation'] : null,
        'code'   => isset($c['weather_code']) ? (int) $c['weather_code'] : null,
    ] + weather_describe(isset($c['weather_code']) ? (int) $c['weather_code'] : null, (bool) ($c['is_day'] ?? 1));

    $hourly = [];
    $h = $j['hourly'] ?? [];
    foreach (($h['time'] ?? []) as $i => $ts) {
        $code = isset($h['weather_code'][$i]) ? (int) $h['weather_code'][$i] : null;
        $hourly[] = [
            'time'        => date('c', (int) $ts),
            'hour'        => date('G', (int) $ts),
            'temp'        => $round($h['temperature_2m'][$i] ?? null),
            'precip_prob' => $h['precipitation_probability'][$i] ?? null,
            'code'        => $code,
        ] + weather_describe($code, (bool) ($h['is_day'][$i] ?? 1));
    }

    $daily = [];
    $d = $j['daily'] ?? [];
    foreach (($d['time'] ?? []) as $i => $ts) {
        $date = (new DateTimeImmutable('@' . (int) $ts))->setTimezone(new DateTimeZone(date_default_timezone_get()));
        $code = isset($d['weather_code'][$i]) ? (int) $d['weather_code'][$i] : null;
        $daily[] = [
            'date'        => $date->format('Y-m-d'),
            'weekday'     => cz_weekday($date),
            'max'         => $round($d['temperature_2m_max'][$i] ?? null),
            'min'         => $round($d['temperature_2m_min'][$i] ?? null),
            'precip_sum'  => isset($d['precipitation_sum'][$i]) ? round((float) $d['precipitation_sum'][$i], 1) : null,
            'precip_prob' => $d['precipitation_probability_max'][$i] ?? null,
            'sunrise'     => isset($d['sunrise'][$i]) ? date('G:i', (int) $d['sunrise'][$i]) : null,
            'sunset'      => isset($d['sunset'][$i]) ? date('G:i', (int) $d['sunset'][$i]) : null,
            'code'        => $code,
        ] + weather_describe($code, true);
    }

    return ['current' => $current, 'hourly' => $hourly, 'daily' => $daily];
}

/**
 * Počasí z cache, případně čerstvě stažené.
 * Vrací ['city', 'fetched_at', 'stale', 'current', 'hourly', 'daily'] nebo null (nic nemáme).
 * Když Open-Meteo nejde, vrátí poslední uložená data se stale = true.
 */
function weather_get(bool $forceRefresh = false): ?array
{
    $file = weather_cache_file();
    $cache = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;
    $age = $cache ? time() - (int) ($cache['fetched_at'] ?? 0) : PHP_INT_MAX;
    $recentError = $cache && time() - (int) ($cache['error_at'] ?? 0) < WEATHER_RETRY_AFTER;

    if (!$forceRefresh && $cache && ($age < WEATHER_TTL || $recentError)) {
        return weather_present($cache, $age >= WEATHER_TTL);
    }

    // Zámek, aby současně stahoval jen jeden požadavek
    $lock = fopen($file . '.lock', 'c');
    if ($lock && !flock($lock, LOCK_EX | LOCK_NB)) {
        fclose($lock);
        return $cache ? weather_present($cache, $age >= WEATHER_TTL) : null;
    }
    try {
        $data = weather_fetch_remote();
        $cache = $data + ['fetched_at' => time()];
        file_put_contents($file, json_encode($cache, JSON_UNESCAPED_UNICODE), LOCK_EX);
        return weather_present($cache, false);
    } catch (Throwable $e) {
        app_log('warning', 'Počasí: ' . $e->getMessage());
        if ($cache) {
            $cache['error_at'] = time();
            file_put_contents($file, json_encode($cache, JSON_UNESCAPED_UNICODE), LOCK_EX);
            return weather_present($cache, true);
        }
        return null;
    } finally {
        if ($lock) {
            flock($lock, LOCK_UN);
            fclose($lock);
        }
    }
}

function weather_present(array $cache, bool $stale): array
{
    $today = date('Y-m-d');
    // Starší cache může začínat včerejškem – odfiltrujeme minulé dny a hodiny
    $daily = array_values(array_filter($cache['daily'] ?? [], static fn ($d) => $d['date'] >= $today));
    $hourStart = strtotime(date('Y-m-d H:00:00'));
    $hourly = array_values(array_filter($cache['hourly'] ?? [], static fn ($h) => strtotime($h['time']) >= $hourStart));
    return [
        'city'       => (string) setting('CITY_NAME'),
        'fetched_at' => date('c', (int) $cache['fetched_at']),
        'stale'      => $stale,
        'current'    => $cache['current'] ?? null,
        'hourly'     => $hourly,
        'daily'      => $daily,
    ];
}
