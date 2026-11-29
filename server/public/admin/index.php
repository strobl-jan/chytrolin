<?php
declare(strict_types=1);
require __DIR__ . '/../../src/bootstrap.php';
$admin = require_admin();

$devices = db_all('SELECT * FROM devices ORDER BY name');
$today = now()->setTime(0, 0);
$upcoming = event_occurrences($today, $today->modify('+14 days'));
$recipeCount = (int) db_one("SELECT COUNT(*) AS n FROM recipes WHERE status = 'published'")['n'];
$draftCount = (int) db_one("SELECT COUNT(*) AS n FROM recipes WHERE status = 'draft'")['n'];
$weather = weather_get();
$nd = day_info($today);

admin_header('Přehled', $admin);
?>
<h1>Přehled</h1>

<div class="card">
  <strong><?= e(ucfirst(cz_weekday($today)) . ' ' . cz_date($today)) ?></strong>
  · svátek: <?= e($nd['names'] ?: ($nd['note'] ?? '—')) ?>
  <?php if ($nd['holiday']): ?> · <span class="badge warn"><?= e($nd['holiday']) ?></span><?php endif; ?>
  <br>
  <?php if ($weather): ?>
    Počasí <?= e($weather['city']) ?>: <?= e($weather['current']['temp']) ?> °C, <?= e($weather['current']['text']) ?>
    <span class="muted">(staženo <?= e(date('G:i', strtotime($weather['fetched_at']))) ?><?= $weather['stale'] ? ', <strong>starší data – Open-Meteo neodpovídá</strong>' : '' ?>)</span>
  <?php else: ?>
    <span class="badge err">Počasí není k dispozici</span> <span class="muted">– podívejte se do storage/logs.</span>
  <?php endif; ?>
</div>

<h2>Zařízení</h2>
<?php if (!$devices): ?>
  <p class="muted">Zatím žádné. <a href="/admin/devices.php">Přidat tablet</a></p>
<?php else: ?>
<div class="table-wrap"><table>
  <tr><th>Název</th><th>Naposledy online</th><th>Baterie</th><th>Verze webu</th><th>APK</th></tr>
  <?php foreach ($devices as $d): $online = $d['last_seen_at'] && time() - strtotime($d['last_seen_at']) < 600; ?>
  <tr>
    <td><?= e($d['name']) ?></td>
    <td><span class="badge <?= $online ? '' : 'err' ?>"><?= e(ago($d['last_seen_at'])) ?></span></td>
    <td><?= $d['battery_pct'] === null ? '<span class="muted">—</span>' : e($d['battery_pct']) . ' %' . ($d['is_charging'] ? ' ⚡' : '') ?></td>
    <td><?= e($d['web_version'] ?? '—') ?><?= $d['web_version'] && $d['web_version'] !== app_version() ? ' <span class="badge warn">čeká na obnovení</span>' : '' ?></td>
    <td><?= e($d['apk_version'] ?? '—') ?></td>
  </tr>
  <?php endforeach; ?>
</table></div>
<?php endif; ?>

<h2>Nejbližších 14 dní</h2>
<?php if (!$upcoming): ?>
  <p class="muted">Nic naplánováno. <a href="/admin/events.php?action=new">Přidat událost</a></p>
<?php else: ?>
<div class="table-wrap"><table>
  <tr><th>Den</th><th>Čas</th><th>Událost</th><th></th></tr>
  <?php foreach ($upcoming as $o): $d = new DateTimeImmutable($o['start']); ?>
  <tr>
    <td><?= e(cz_weekday($d) . ' ' . cz_date($d)) ?></td>
    <td><?= e($o['time_text']) ?></td>
    <td><?= e($o['title']) ?><?= $o['recurrence'] === 'yearly' ? ' <span class="badge">ročně</span>' : '' ?><?= $o['remind_minutes'] !== null ? ' 🔔' : '' ?></td>
    <td><a href="/admin/events.php?action=edit&id=<?= $o['event_id'] ?>">Upravit</a></td>
  </tr>
  <?php endforeach; ?>
</table></div>
<?php endif; ?>

<h2>Recepty</h2>
<p><?= $recipeCount ?> publikovaných<?= $draftCount ? ", $draftCount konceptů" : '' ?>. <a href="/admin/recipes.php">Spravovat recepty</a></p>
<?php admin_footer();
