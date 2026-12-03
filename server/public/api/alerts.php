<?php
/**
 * Upozornění (odpočty a budíky).
 * GET   aktivní upozornění + čas serveru
 * POST  {action: add, in_minutes|at, label} | {action: dismiss|cancel, id} | {action: snooze, id, minutes}
 */
declare(strict_types=1);
require __DIR__ . '/../../src/bootstrap.php';
api_boot();
require_device();

if (request_method() === 'POST') {
    require_app_header();
    $in = json_input();
    $id = (int) ($in['id'] ?? 0);
    switch ((string) ($in['action'] ?? '')) {
        case 'add':
            [$alert, $err] = alert_add($in, 'tablet');
            $err ? json_error($err, 422) : json_out(['ok' => true, 'alert' => $alert]);
            // no break (json_out končí)
        case 'dismiss':
        case 'cancel':
            alert_dismiss($id);
            json_out(['ok' => true]); // už zrušené = taky v pořádku
            // no break
        case 'snooze':
            alert_snooze($id, (int) ($in['minutes'] ?? ALERTS_SNOOZE_MINUTES))
                ? json_out(['ok' => true]) : json_error('Upozornění nenalezeno.', 404);
            // no break
        default:
            json_error('Neznámá akce.', 400);
    }
}
json_out(['now' => (int) round(microtime(true) * 1000), 'alerts' => alerts_active()]);
