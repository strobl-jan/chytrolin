<?php
/**
 * Rodinná appka – kalendář mámy.
 * GET                    události od dneška na 60 dní
 * GET ?id=N              jedna událost (pro úpravu)
 * POST {action: create|update|delete, id?, title, start_date, all_day, start_time, end_time, recurrence, remind_minutes, note}
 */
declare(strict_types=1);
require __DIR__ . '/../../src/bootstrap.php';
api_boot();
$user = require_family('can_calendar');

if (request_method() === 'POST') {
    $in = json_input();
    $action = (string) ($in['action'] ?? 'create');
    $id = (int) ($in['id'] ?? 0);
    if ($action !== 'create' && !event_get($id)) {
        json_error('Událost už neexistuje.', 404);
    }
    if ($action === 'delete') {
        event_delete($id);
        json_out(['ok' => true]);
    }
    [$data, $errors] = event_validate($in);
    if ($errors) {
        json_out(['error' => reset($errors), 'fields' => $errors], 422);
    }
    if ($action === 'update') {
        event_update($id, $data);
    } else {
        $id = event_create($data, 'family', $user['name']);
    }
    json_out(['ok' => true, 'id' => $id]);
}

if (isset($_GET['id'])) {
    $e = event_get((int) $_GET['id']);
    if (!$e) {
        json_error('Událost neexistuje.', 404);
    }
    $s = new DateTimeImmutable($e['starts_at']);
    $end = $e['ends_at'] ? new DateTimeImmutable($e['ends_at']) : null;
    json_out(['event' => [
        'id' => (int) $e['id'], 'title' => $e['title'], 'note' => $e['note'], 'all_day' => (bool) $e['all_day'],
        'start_date' => $s->format('Y-m-d'), 'start_time' => $e['all_day'] ? '' : $s->format('H:i'),
        'end_date' => $end ? $end->format('Y-m-d') : '', 'end_time' => $end && !$e['all_day'] ? $end->format('H:i') : '',
        'recurrence' => $e['recurrence'], 'remind_minutes' => $e['remind_minutes'] === null ? null : (int) $e['remind_minutes'],
        'created_by' => $e['created_by'], 'source' => $e['source'],
    ]]);
}

$from = now()->setTime(0, 0);
json_out(['occurrences' => event_occurrences($from, $from->modify('+60 days'))]);
