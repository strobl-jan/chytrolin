<?php
/**
 * POST JSON: tablet hlásí poslech, ze kterého nic nebylo (oslovení zachyceno, ale nikdo nepromluvil).
 * Ukládá se jen řádek do logu asistenta (bez zvuku) – pro ladění poslechu v adminu.
 */
declare(strict_types=1);
require __DIR__ . '/../../src/bootstrap.php';
api_boot();
$device = require_device();
if (request_method() !== 'POST') {
    json_error('Použijte POST.', 405);
}
require_app_header();
$in = json_input();
$GLOBALS['ASSISTANT_LAST_LOG_ID'] = 0;
assistant_log($device, 'query', null, null, null, 'error', 'Nic neslyšel – po spuštění nikdo nepromluvil (nebo moc potichu)');
voice_debug_attach((int) $GLOBALS['ASSISTANT_LAST_LOG_ID'], $in, '', '');
json_out(['ok' => true]);
