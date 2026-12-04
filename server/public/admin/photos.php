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
            flash($s['errors'] ? 'error' : 'ok', sprintf('Hotovo: nové %d, smazané na OneDrivu %d, přeskočené %d, chyby %d%s.', $s['new'], $s['deleted'], $s['skipped'], count($s['errors']),
                $s['remaining'] ? sprintf(', zbývá %d – dokončí cron', $s['remaining']) : '')
                . ($s['errors'] ? ' První chyba: ' . $s['errors'][0] : ''));
        } catch (Throwable $e) {
            flash('error', 'Synchronizace selhala: ' . $e->getMessage());
        }
    }
    redirect('/admin/photos.php');
}

$status = @json_decode((string) @file_get_contents(storage_path('cache/photos_sync_status.json')), true);
$photos = db_all('SELECT * FROM photos ORDER BY added_at DESC LIMIT 300');
$counts = db_one('SELECT SUM(hidden = 0 AND deleted_at IS NULL AND file IS NOT NULL) AS visible, SUM(skipped IS NOT NULL) AS skipped FROM photos');
admin_header('Fotky', $admin);
?>
<h1>Rodinné fotky</h1>
<div class="card">
  <?php if (photos_remote() === ''): ?>
    <span class="badge warn">OneDrive pro fotky není nastavený</span> – <code>RCLONE_PHOTOS_REMOTE</code> v config.php (návod docs/DEPLOY.md krok 7).<br>
  <?php else: ?>
  Zdroj: <code><?= e(photos_remote()) ?></code> přes rclone<?= ($p = rclone_problem()) ? ' <span class="badge err">' . e($p) . '</span>' : '' ?>, synchronizace každých 15 minut.
  Podsložka = od koho fotka je (pojmenujte ji ve 2. pádě, např. „Jany“ → „Nová fotka od Jany“).<br>
  <?php endif; ?>
  <?php if ($status): ?>
    Poslední synchronizace <?= e(date('j. n. G:i', (int) $status['at'])) ?>:
    <?= $status['ok'] ? '<span class="badge">OK</span>' : '<span class="badge err">chyba</span> ' . e($status['error'] ?? '') ?>
  <?php else: ?>
    <span class="badge warn">Zatím neproběhla</span>
  <?php endif; ?>
  · na tabletu <?= (int) $counts['visible'] ?> fotek<?= $counts['skipped'] ? ', přeskočeno ' . (int) $counts['skipped'] . ' (např. HEIC)' : '' ?>
  · HEIC: <?= heic_supported() ? '<span class="badge">podporováno</span>' : '<span class="badge warn">bez podpory (chybí Imagick s libheif)</span>' ?>
  <form method="post" class="form-actions"><?= csrf_field() ?><input type="hidden" name="do" value="sync">
    <button class="btn" type="submit">Synchronizovat teď</button></form>
</div>
<?php if ($photos): ?>
<div class="photo-grid">
  <?php foreach ($photos as $p): ?>
  <div class="photo-cell<?= $p['hidden'] || $p['deleted_at'] ? ' off' : '' ?>">
    <?php if ($p['file']): ?><img src="/api/photo.php?id=<?= (int) $p['id'] ?>&size=thumb" alt="" loading="lazy"><?php else: ?><div class="ph-skip"><?= e($p['skipped'] ?? '—') ?></div><?php endif; ?>
    <div class="ph-meta"><?= e($p['uploader'] ?? '?') ?> · <?= e(format_dt($p['added_at'])) ?>
      <?= $p['deleted_at'] ? '<br><span class="badge err">smazáno na OneDrivu</span>' : '' ?></div>
    <?php if ($p['file'] && !$p['deleted_at']): ?>
    <form method="post"><?= csrf_field() ?><input type="hidden" name="do" value="toggle"><input type="hidden" name="id" value="<?= (int) $p['id'] ?>">
      <button class="btn small <?= $p['hidden'] ? '' : 'secondary' ?>" type="submit"><?= $p['hidden'] ? 'Zobrazit' : 'Skrýt' ?></button></form>
    <?php endif; ?>
  </div>
  <?php endforeach; ?>
</div>
<?php else: ?>
  <p class="muted">Zatím žádné fotky.</p>
<?php endif; ?>
<?php admin_footer();
