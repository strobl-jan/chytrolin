<?php
/**
 * GET   připomínky, které mají být teď zobrazené
 * POST  {event_id, occurrence_date}  potvrzení „Rozumím“
 */
declare(strict_types=1);
require __DIR__ . '/../../src/bootstrap.php';
api_boot();
require_device();

if (request_method() === 'POST') {
    require_app_header();
    $in = json_input();
    $ok = reminder_acknowledge((int) ($in['event_id'] ?? 0), (string) ($in['occurrence_date'] ?? ''));
    $ok ? json_out(['ok' => true]) : json_error('Připomínka nenalezena.', 404);
}

json_out(['reminders' => reminders_due(now())]);
