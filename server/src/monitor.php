<?php
/**
 * Hlídání tabletu: když se tablet dlouho neozve nebo mu dochází baterie, pošle se upozornění
 * členům rodiny, kteří mají v adminu zapnuté „Hlídání tabletu“. Spouští cron/monitor.php každých 5 minut.
 * V noci (noční režim z nastavení) se o výpadku neupozorňuje – pokud trvá, přijde upozornění ráno.
 */
declare(strict_types=1);

const MONITOR_OFFLINE_MINUTES = 30;
const MONITOR_LOW_BATTERY = 15;
const MONITOR_BATTERY_OK = 30;

/** Tablet (nejdéle aktivní zařízení) a jeho stav pro rodinnou appku. */
function tablet_status(): ?array
{
    $d = db_one('SELECT * FROM devices ORDER BY last_seen_at IS NULL, last_seen_at DESC LIMIT 1');
    if (!$d) {
        return null;
    }
    $seen = $d['last_seen_at'] ? new DateTimeImmutable($d['last_seen_at']) : null;
    $minutes = $seen ? (int) floor((now()->getTimestamp() - $seen->getTimestamp()) / 60) : null;
    return [
        'name' => $d['name'],
        'online' => $minutes !== null && $minutes < 10,
        'last_seen' => $seen ? ($minutes < 2 ? 'právě teď' : ($minutes < 60 ? "před $minutes min" : message_when_text($seen))) : 'zatím nikdy',
        'minutes' => $minutes,
        'battery' => $d['battery_pct'] === null ? null : (int) $d['battery_pct'],
        'charging' => $d['is_charging'] === null ? null : (bool) $d['is_charging'],
    ];
}

function monitor_is_night(DateTimeImmutable $now): bool
{
    $toMin = static function (string $hhmm): int { [$h, $m] = array_map('intval', explode(':', $hhmm) + [1 => 0]); return $h * 60 + $m; };
    $start = $toMin((string) (setting('NIGHT_START') ?: '22:00'));
    $end = $toMin((string) (setting('NIGHT_END') ?: '6:30'));
    $m = (int) $now->format('G') * 60 + (int) $now->format('i');
    return $start > $end ? ($m >= $start || $m < $end) : ($m >= $start && $m < $end);
}

/** Jeden průchod hlídání. Vrací popis, co se stalo (pro výpis cronu). */
function monitor_run(): string
{
    $st = tablet_status();
    if (!$st) {
        return 'Žádný spárovaný tablet.';
    }
    $state = setting('MONITOR_STATE');
    $state = is_array($state) ? $state : [];
    $state += ['offline' => false, 'battery' => false];
    $log = [];
    $now = now();
    $offlineLimit = (int) config('MONITOR_OFFLINE_MINUTES', MONITOR_OFFLINE_MINUTES);

    if ($st['minutes'] !== null && $st['minutes'] >= $offlineLimit) {
        if (!$state['offline'] && !monitor_is_night($now)) {
            $n = push_to_watchers(['title' => 'Tablet se neozývá', 'tag' => 'tablet-offline', 'url' => '/rodina/',
                'body' => "Tablet je offline {$st['last_seen']}. Možná je vypnutý, vybitý nebo bez Wi-Fi."]);
            $state['offline'] = true;
            $log[] = "offline – upozornění odesláno ($n)";
        } else {
            $log[] = 'offline' . ($state['offline'] ? ' (už ohlášeno)' : ' (noc – počká se do rána)');
        }
    } elseif ($state['offline'] && $st['minutes'] !== null && $st['minutes'] < 10) {
        push_to_watchers(['title' => 'Tablet je zase online', 'body' => 'Všechno zase běží.', 'tag' => 'tablet-offline', 'url' => '/rodina/']);
        $state['offline'] = false;
        $log[] = 'zase online – upozornění odesláno';
    }

    if ($st['battery'] !== null && $st['online']) {
        if ($st['battery'] <= MONITOR_LOW_BATTERY && !$st['charging'] && !$state['battery']) {
            push_to_watchers(['title' => 'Tabletu dochází baterie', 'tag' => 'tablet-battery', 'url' => '/rodina/',
                'body' => "Baterie má {$st['battery']} % a tablet se nenabíjí. Připomeň mámě nabíječku."]);
            $state['battery'] = true;
            $log[] = "baterie {$st['battery']} % – upozornění odesláno";
        } elseif ($state['battery'] && ($st['charging'] || $st['battery'] >= MONITOR_BATTERY_OK)) {
            $state['battery'] = false;
            $log[] = 'baterie v pořádku';
        }
    }
    setting_save('MONITOR_STATE', $state);
    return 'Tablet: ' . ($st['online'] ? 'online' : 'offline') . ", naposledy {$st['last_seen']}, baterie "
        . ($st['battery'] ?? '?') . ' %' . ($log ? ' – ' . implode(', ', $log) : '');
}
