<?php
/** Admin: log hlasového asistenta (uchovává se 30 dní). */
declare(strict_types=1);
require __DIR__ . '/../../src/bootstrap.php';
$admin = require_admin();

$rows = db_all('SELECT l.*, d.name AS device FROM assistant_log l LEFT JOIN devices d ON d.id = l.device_id ORDER BY l.id DESC LIMIT 200');
$stats = db_one("SELECT COUNT(*) AS n, SUM(status = 'ok') AS ok, SUM(status = 'limit') AS lim, SUM(status = 'error') AS err,
    SUM(input_tokens) AS tin, SUM(output_tokens) AS tout FROM assistant_log WHERE created_at >= ?", [db_datetime(now()->setTime(0, 0))]);
admin_header('Asistent', $admin);
$labels = ['ok' => ['', 'OK'], 'limit' => ['warn', 'limit'], 'error' => ['err', 'chyba'], 'off' => ['warn', 'vypnuto']];
?>
<h1>Asistent</h1>
<div class="card">
  <strong>Model:</strong> <?= e(config('GEMINI_MODEL')) ?>
  · <?= gemini_enabled() ? '<span class="badge">klíč nastaven</span>' : '<span class="badge err">chybí GEMINI_API_KEY</span>' ?><br>
  <strong>Dnes:</strong> <?= (int) $stats['n'] ?> dotazů (<?= (int) $stats['ok'] ?> OK, <?= (int) $stats['lim'] ?> limit, <?= (int) $stats['err'] ?> chyb),
  tokeny <?= number_format((int) $stats['tin'], 0, ',', ' ') ?> / <?= number_format((int) $stats['tout'], 0, ',', ' ') ?>.
  <div class="hint">Free tier: Google může data použít ke zlepšení služeb. Log se maže po 30 dnech. Ladění oslovení: <a href="/wake-test.html">/wake-test.html</a> (na tabletu).</div>
</div>
<div class="card">
  <strong>Ladění poslechu:</strong> <?= setting('VOICE_DEBUG') ? '<span class="badge">zapnuto – nahrávky se ukládají na 3 dny</span>' : '<span class="badge warn">vypnuto</span>' ?>
  (zapíná se v <a href="/admin/settings.php">Nastavení</a>).
  <div class="hint">Sloupec <em>Poslech</em>: jak se Chytrolín spustil, za jak dlouho začala řeč, jak dlouhá byla nahrávka a proč skončila.
    Úrovně jsou šum / práh / nejhlasitější místo. <strong>Konec „pauza“ uprostřed věty</strong> → prodlužte pauzu v Nastavení.
    <strong>Špička jen málo nad prahem</strong> → mluví daleko nebo potichu. <strong>„Nikdo nemluvil“ po oslovení</strong> → oslovení spustilo samo (třeba televize)
    nebo se začalo mluvit až pozdě.</div>
</div>
<?php if (!$rows): ?>
  <p class="muted">Zatím žádné dotazy.</p>
<?php else: ?>
<div class="table-wrap"><table>
  <tr><th>Kdy</th><th>Druh</th><th>Poslech</th><th>Rozuměl</th><th>Odpověď</th><th>Nástroje</th><th>Stav</th></tr>
  <?php foreach ($rows as $r): [$cls, $lab] = $labels[$r['status']] ?? ['', $r['status']]; ?>
  <tr>
    <td class="muted"><?= e(format_dt($r['created_at'])) ?><br><?= e($r['device'] ?? 'admin') ?></td>
    <td><?= e(['query' => 'dotaz', 'dictation' => 'diktování', 'photo' => 'fotka', 'confirm' => 'potvrzení'][$r['mode']] ?? $r['mode']) ?></td>
    <td class="muted"><?= voice_cell($r) ?></td>
    <td><?= e($r['transcript'] ?? '—') ?></td>
    <td><?= e($r['reply'] ?? '—') ?><?= $r['error'] ? '<br><span class="muted">' . e($r['error']) . '</span>' : '' ?></td>
    <td class="muted"><?= e($r['tools'] ?? '') ?></td>
    <td><span class="badge <?= $cls ?>"><?= e($lab) ?></span><?= $r['duration_ms'] ? '<br><span class="muted">' . round($r['duration_ms'] / 1000, 1) . ' s</span>' : '' ?></td>
  </tr>
  <?php endforeach; ?>
</table></div>
<?php endif; ?>
<?php admin_footer();

/** Buňka „Poslech“: spuštění, časy, důvod konce, úrovně, přehrávač. */
function voice_cell(array $r): string
{
    if (!$r['source'] && !$r['end_reason']) {
        return '';
    }
    $src = match ($r['source']) {
        'wake' => 'oslovení' . ($r['wake_text'] ? ' „' . e($r['wake_text']) . '“' : ''),
        'button' => 'tlačítko',
        'follow' => 'navazující',
        default => '?',
    };
    $end = ['silence' => 'pauza', 'max' => 'časový limit', 'manual' => 'ručně', 'nospeech' => 'nikdo nemluvil'][$r['end_reason']] ?? '';
    $sec = static fn ($ms) => $ms === null ? '–' : number_format($ms / 1000, 1, ',', '') . ' s';
    $out = $src . '<br>' . ($r['speech_ms'] !== null ? 'řeč po ' . $sec($r['speech_ms']) . ' · ' : '')
        . 'nahrávka ' . $sec($r['rec_ms']) . ($end ? ' · konec: ' . e($end) : '');
    if ($r['levels']) {
        $out .= '<br>úrovně ' . e($r['levels']);
    }
    if ($r['audio_file']) {
        $out .= '<br><audio controls preload="none" src="/admin/voice_audio.php?id=' . (int) $r['id'] . '"></audio>';
    }
    return $out;
}
