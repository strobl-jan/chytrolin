<?php
/** Admin: Naše videa – stav, přejmenování, skrytí. Videa samotná jsou jen na OneDrivu. */
declare(strict_types=1);
require __DIR__ . '/../../src/bootstrap.php';
$admin = require_admin();

if (request_method() === 'POST') {
    csrf_verify();
    $do = (string) ($_POST['do'] ?? '');
    $id = (int) ($_POST['id'] ?? 0);
    $row = $id ? db_one('SELECT * FROM library_videos WHERE id = ?', [$id]) : null;
    switch ($do) {
        case 'save':
            $title = mb_substr(trim((string) ($_POST['title'] ?? '')), 0, 200);
            if ($row && $title !== '') {
                db_query('UPDATE library_videos SET title = ?, hidden = ? WHERE id = ?', [$title, isset($_POST['visible']) ? 0 : 1, $id]);
                flash('ok', 'Uloženo.');
            }
            break;
        case 'retry':
            db_query("UPDATE library_videos SET status = 'pending', attempts = 0, error = NULL WHERE id = ?", [$id]);
            flash('ok', 'Video se zkusí připravit znovu při příštím běhu cronu (do 15 minut).');
            break;
        case 'reset':
            db_query('UPDATE library_videos SET position_s = 0, watched_at = NULL WHERE id = ?', [$id]);
            flash('ok', 'Video bude zase jako nové.');
            break;
        case 'check':
            try {
                $s = library_sync(false);
                flash('ok', sprintf('Nalezeno videí: %d. Převod proběhne v cronu (může trvat desítky minut na díl).', $s['found']));
            } catch (Throwable $e) {
                flash('error', 'Kontrola selhala: ' . $e->getMessage());
            }
            break;
    }
    redirect('/admin/library.php');
}

$status = @json_decode((string) @file_get_contents(storage_path('cache/video_sync_status.json')), true);
$rows = db_all('SELECT * FROM library_videos');
usort($rows, static fn ($a, $b) => strnatcasecmp($a['title'], $b['title']));
$free = @disk_free_space(storage_path());
$size = static fn (?int $b) => $b === null ? '' : ($b >= 1e9 ? number_format($b / 1e9, 1, ',', ' ') . ' GB' : number_format($b / 1e6, 0, ',', ' ') . ' MB');
$labels = ['pending' => ['warn', 'čeká na cron'], 'ready' => ['', 'na tabletu'], 'error' => ['err', 'chyba']];
admin_header('Naše videa', $admin);
?>
<h1>Naše videa</h1>
<div class="card">
  <?php if (library_remote() !== ''): ?>
    Zdroj: <code><?= e(library_remote()) ?></code> přes rclone<?= ($p = rclone_problem()) ? ' <span class="badge err">' . e($p) . '</span>' : '' ?>.
  <?php else: ?>
    <span class="badge warn">OneDrive pro videa není nastavený</span> (<code>RCLONE_VIDEO_REMOTE</code> v config.php).
  <?php endif; ?>
  Tablet hraje videa přímo z OneDrivu. Video ve formátu, který tablet neumí (MKV, AC3/DTS, HEVC…), server jednou převede
  a MP4 nahraje na OneDrive do <code><?= e(LIBRARY_CONVERTED_DIR) ?>/</code> – na serveru je jen dočasně během převodu
  (potřebuje volné místo zhruba dvojnásobek velikosti videa).<br>
  ffmpeg: <?= library_tools_ok() ? '<span class="badge">OK</span>' : '<span class="badge err">chybí – sudo apt install ffmpeg</span>' ?>
  <?= $free !== false ? '· volno na disku serveru ' . e($size((int) $free)) : '' ?><br>
  <?php if ($status): ?>
    Poslední běh cronu <?= e(date('j. n. G:i', (int) $status['at'])) ?>:
    <?= !empty($status['running']) ? '<span class="badge warn">právě převádí</span>' : ($status['ok'] ? '<span class="badge">OK</span>' : '<span class="badge err">chyba</span> ' . e($status['error'] ?? '')) ?>
  <?php else: ?>
    <span class="badge warn">Cron video_sync.php zatím neběžel</span>
  <?php endif; ?>
  <form method="post" class="form-actions"><?= csrf_field() ?><input type="hidden" name="do" value="check">
    <button class="btn" type="submit">Zkontrolovat nová videa</button></form>
</div>
<div class="table-wrap"><table>
  <tr><th>Název na tabletu</th><th>Soubor</th><th>Stav</th><th>Délka</th><th>Zobrazit</th><th></th></tr>
  <?php foreach ($rows as $r): $fid = 'lib' . (int) $r['id']; [$cls, $label] = $labels[$r['status']] ?? ['warn', $r['status']]; ?>
  <tr>
    <td><input form="<?= $fid ?>" type="text" name="title" value="<?= e($r['title']) ?>" maxlength="200" required style="min-width:20em"></td>
    <td class="muted"><?= e($r['source_name']) ?><br><?= $r['source_size'] ? e($size((int) $r['source_size'])) : '' ?>
      <?= $r['status'] === 'ready' ? ($r['converted'] ? ' · převedeno pro tablet' : ' · hraje se přímo') : '' ?></td>
    <td><span class="badge <?= $cls ?>"><?= e($label) ?></span>
      <?= $r['error'] ? '<br><small>' . e($r['error']) . '</small>' : '' ?>
      <?= $r['position_s'] ? '<br><small>rozkoukáno ' . e(gmdate($r['position_s'] >= 3600 ? 'G:i:s' : 'i:s', (int) $r['position_s'])) . '</small>' : '' ?></td>
    <td><?= $r['duration_s'] ? e((string) round($r['duration_s'] / 60)) . ' min' : '—' ?></td>
    <td><input form="<?= $fid ?>" type="checkbox" name="visible"<?= $r['hidden'] ? '' : ' checked' ?>></td>
    <td class="actions">
      <form method="post" id="<?= $fid ?>"><?= csrf_field() ?><input type="hidden" name="do" value="save"><input type="hidden" name="id" value="<?= (int) $r['id'] ?>"><button class="btn small" type="submit">Uložit</button></form>
      <?php if ($r['status'] === 'error'): ?>
      <form method="post"><?= csrf_field() ?><input type="hidden" name="do" value="retry"><input type="hidden" name="id" value="<?= (int) $r['id'] ?>"><button class="btn small secondary" type="submit">Zkusit znovu</button></form>
      <?php endif; ?>
      <?php if ($r['status'] === 'ready'): ?>
      <a class="btn small secondary" href="/api/library_file.php?id=<?= (int) $r['id'] ?>" target="_blank" rel="noopener">Přehrát</a>
      <?php endif; ?>
      <?php if ($r['position_s'] || $r['watched_at']): ?>
      <form method="post"><?= csrf_field() ?><input type="hidden" name="do" value="reset"><input type="hidden" name="id" value="<?= (int) $r['id'] ?>"><button class="btn small secondary" type="submit">Jako nové</button></form>
      <?php endif; ?>
    </td>
  </tr>
  <?php endforeach; ?>
  <?php if (!$rows): ?><tr><td colspan="6" class="muted">Zatím žádná videa.</td></tr><?php endif; ?>
</table></div>
<p class="muted">Video odstraníte smazáním na OneDrivu (zmizí i jeho převedená verze). Jen ho schovat jde zaškrtávátkem Zobrazit.</p>
<?php admin_footer();
