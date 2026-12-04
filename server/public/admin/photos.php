<?php
/** Admin: rodinné fotky z OneDrivu – přehled, skrytí, ruční synchronizace. */
declare(strict_types=1);
require __DIR__ . '/../../src/bootstrap.php';
$admin = require_admin();

if (request_method() === 'POST') {
    csrf_verify();
    $do = (string) ($_POST['do'] ?? '');
    if ($do === 'toggle') {
        db_query('UPDATE photos SET hidden = 1 - hidden WHERE id = ?', [(int) $_POST['id']]);
    } elseif ($do === 'sync') {
        set_time_limit(300);
        try {
            $s = photos_sync();
            flash($s['errors'] ? 'error' : 'ok', sprintf('Hotovo: nové %d, smazané na OneDrivu %d, chyby %d.', $s['new'], $s['deleted'], count($s['errors']))
                . ($s['errors'] ? ' První chyba: ' . $s['errors'][0] : ''));
        } catch (Throwable $e) {
            flash('error', 'Synchronizace selhala: ' . $e->getMessage());
        }
    }
    redirect('/admin/photos.php');
}

$status = @json_decode((string) @file_get_contents(storage_path('cache/photos_sync_status.json')), true);
$photos = db_all('SELECT * FROM photos ORDER BY added_at DESC LIMIT 300');
$counts = db_one('SELECT SUM(hidden = 0) AS visible FROM photos');
admin_header('Fotky', $admin);
?>
<h1>Rodinné fotky</h1>
<div class="card">
  <?php if (photos_remote() === ''): ?>
    <span class="badge warn">OneDrive pro fotky není nastavený</span> – <code>RCLONE_PHOTOS_REMOTE</code> v config.php (návod docs/DEPLOY.md krok 7).<br>
  <?php else: ?>
  Zdroj: <code><?= e(photos_remote()) ?></code> přes rclone<?= ($p = rclone_problem()) ? ' <span class="badge err">' . e($p) . '</span>' : '' ?>, synchronizace každých 15 minut.
  Podsložka = od koho fotka je (např. „Honza“ → na tabletu „Nová fotka · Honza“).<br>
  <?php endif; ?>
  <?php if ($status): ?>
    Poslední synchronizace <?= e(date('j. n. G:i', (int) $status['at'])) ?>:
    <?= $status['ok'] ? '<span class="badge">OK</span>' : '<span class="badge err">chyba</span> ' . e($status['error'] ?? '') ?>
  <?php else: ?>
    <span class="badge warn">Zatím neproběhla</span>
  <?php endif; ?>
  · na tabletu <?= (int) $counts['visible'] ?> fotek. Fotky zůstávají jen na OneDrivu – tablet si je bere přímo odtud
  (zmenšené OneDrivem, i HEIC z iPhonu), server si pamatuje jen seznam.
  <form method="post" class="form-actions"><?= csrf_field() ?><input type="hidden" name="do" value="sync">
    <button class="btn" type="submit">Synchronizovat teď</button></form>
</div>
<?php if ($photos): ?>
<div class="photo-grid">
  <?php foreach ($photos as $p): ?>
  <div class="photo-cell<?= $p['hidden'] ? ' off' : '' ?>">
    <img src="/api/photo.php?id=<?= (int) $p['id'] ?>&size=thumb" alt="" loading="lazy">
    <div class="ph-meta"><?= e($p['uploader'] ?? '?') ?> · <?= e(format_dt($p['added_at'])) ?></div>
    <form method="post"><?= csrf_field() ?><input type="hidden" name="do" value="toggle"><input type="hidden" name="id" value="<?= (int) $p['id'] ?>">
      <button class="btn small <?= $p['hidden'] ? '' : 'secondary' ?>" type="submit"><?= $p['hidden'] ? 'Zobrazit' : 'Skrýt' ?></button></form>
  </div>
  <?php endforeach; ?>
</div>
<?php else: ?>
  <p class="muted">Zatím žádné fotky.</p>
<?php endif; ?>
<?php admin_footer();
