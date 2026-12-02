<?php
/** Admin: nápady na jídlo, rádia, oblíbená videa a obrázek pozadí tabletu. */
declare(strict_types=1);
require __DIR__ . '/../../src/bootstrap.php';
$admin = require_admin();

$tab = in_array($_GET['tab'] ?? '', ['ideas', 'radio', 'videos', 'background'], true) ? $_GET['tab'] : 'ideas';

if (request_method() === 'POST') {
    csrf_verify();
    $do = (string) ($_POST['do'] ?? '');
    $id = (int) ($_POST['id'] ?? 0);
    $str = static fn (string $k, int $max) => mb_substr(trim((string) ($_POST[$k] ?? '')), 0, $max);
    switch ($do) {
        case 'idea_save':
            $title = $str('title', 150);
            if ($title === '') {
                flash('error', 'Nápad musí mít název.');
                break;
            }
            $tags = implode(',', array_filter(array_map(static fn ($t) => mb_strtolower(trim($t)), explode(',', $str('tags', 255)))));
            $minutes = $str('minutes', 4) === '' ? null : max(0, min(999, (int) $_POST['minutes']));
            $params = [$title, $str('note', 300) ?: null, $minutes, $tags, isset($_POST['active']) ? 1 : 0];
            if ($id) {
                db_query('UPDATE ideas SET title = ?, note = ?, minutes = ?, tags = ?, active = ? WHERE id = ?', [...$params, $id]);
            } else {
                db_query('INSERT INTO ideas (title, note, minutes, tags, active) VALUES (?, ?, ?, ?, ?)', $params);
            }
            flash('ok', 'Nápad uložen.');
            break;
        case 'idea_delete':
            db_query('DELETE FROM ideas WHERE id = ?', [$id]);
            flash('ok', 'Nápad smazán.');
            break;
        case 'radio_save':
            $url = $str('url', 500);
            if ($str('name', 100) === '' || !preg_match('#^https://[^\s]+$#', $url)) {
                flash('error', 'Stanice musí mít název a adresu streamu začínající https:// (tablet jiné nepřehraje).');
                break;
            }
            $params = [$str('name', 100), $str('note', 150) ?: null, $url, (int) ($_POST['sort'] ?? 0), isset($_POST['active']) ? 1 : 0];
            if ($id) {
                db_query('UPDATE radio_stations SET name = ?, note = ?, url = ?, sort = ?, active = ? WHERE id = ?', [...$params, $id]);
            } else {
                db_query('INSERT INTO radio_stations (name, note, url, sort, active) VALUES (?, ?, ?, ?, ?)', $params);
            }
            flash('ok', 'Stanice uložena.');
            break;
        case 'radio_delete':
            db_query('DELETE FROM radio_stations WHERE id = ?', [$id]);
            flash('ok', 'Stanice smazána.');
            break;
        case 'video_save':
            $yt = youtube_id($str('youtube', 300)) ?? (preg_match('/^[A-Za-z0-9_-]{11}$/', $str('youtube', 40)) ? $str('youtube', 40) : null);
            if ($str('title', 150) === '' || !$yt) {
                flash('error', 'Video musí mít název a platný odkaz na YouTube.');
                break;
            }
            $params = [$str('title', 150), $yt, (int) ($_POST['sort'] ?? 0)];
            if ($id) {
                db_query('UPDATE video_favorites SET title = ?, youtube = ?, sort = ? WHERE id = ?', [...$params, $id]);
            } else {
                db_query('INSERT INTO video_favorites (title, youtube, sort) VALUES (?, ?, ?)', $params);
            }
            flash('ok', 'Video uloženo.');
            break;
        case 'video_delete':
            db_query('DELETE FROM video_favorites WHERE id = ?', [$id]);
            flash('ok', 'Video smazáno.');
            break;
        case 'bg_upload':
            $f = $_FILES['image'] ?? null;
            if (!$f || ($f['error'] ?? 1) !== UPLOAD_ERR_OK) {
                flash('error', 'Vyberte obrázek.');
                break;
            }
            $dest = storage_path('backgrounds/background.jpg');
            @mkdir(dirname($dest), 0775, true);
            $err = image_save_resized($f['tmp_name'], $dest, 1920, 1200, 85);
            flash($err ? 'error' : 'ok', $err ?? 'Pozadí nahráno. Tablet se sám obnoví, až bude v klidu (do pár minut).');
            break;
        case 'bg_delete':
            @unlink(storage_path('backgrounds/background.jpg'));
            flash('ok', 'Vlastní pozadí odstraněno – tablet použije výchozí krajinu.');
            break;
    }
    redirect('/admin/media.php?tab=' . $tab);
}

admin_header('Nápady a média', $admin);
$tabs = ['ideas' => 'Nápady na jídlo', 'radio' => 'Rádia', 'videos' => 'Oblíbená videa', 'background' => 'Pozadí'];
?>
<h1>Nápady a média</h1>
<div class="filters">
  <?php foreach ($tabs as $k => $label): ?>
    <a class="btn small<?= $k === $tab ? '' : ' secondary' ?>" href="?tab=<?= $k ?>"><?= e($label) ?></a>
  <?php endforeach; ?>
</div>

<?php if ($tab === 'ideas'):
    $rows = db_all('SELECT * FROM ideas ORDER BY active DESC, title'); ?>
<p class="muted">Krátké nápady, co uvařit (ne recepty). Štítky čárkami; rychlé filtry na tabletu:
  <?= e(implode(', ', array_keys(IDEA_FILTERS))) ?>. Celkem <?= count($rows) ?>.</p>
<form method="post" class="card">
  <?= csrf_field() ?><input type="hidden" name="do" value="idea_save">
  <div class="row">
    <label>Název<input type="text" name="title" maxlength="150" required></label>
    <label>Minut<input type="number" name="minutes" min="0" max="999"></label>
    <label>Štítky<input type="text" name="tags" placeholder="kuřecí,hlavní,rychlé"></label>
  </div>
  <label>Poznámka<input type="text" name="note" maxlength="300" placeholder="Jedna věta, proč to dává smysl"></label>
  <label><input type="checkbox" name="active" checked> Zobrazovat</label>
  <div class="form-actions"><button class="btn" type="submit">Přidat nápad</button></div>
</form>
<div class="table-wrap"><table>
  <tr><th>Název a poznámka</th><th>Min</th><th>Štítky</th><th>Aktivní</th><th></th></tr>
  <?php foreach ($rows as $r): $fid = 'idea' . (int) $r['id']; ?>
  <tr>
    <td><input form="<?= $fid ?>" type="text" name="title" value="<?= e($r['title']) ?>" maxlength="150" required>
        <input form="<?= $fid ?>" type="text" name="note" value="<?= e($r['note'] ?? '') ?>" maxlength="300"></td>
    <td><input form="<?= $fid ?>" type="number" name="minutes" value="<?= e((string) ($r['minutes'] ?? '')) ?>" style="width:5em"></td>
    <td><input form="<?= $fid ?>" type="text" name="tags" value="<?= e($r['tags']) ?>"></td>
    <td><input form="<?= $fid ?>" type="checkbox" name="active"<?= $r['active'] ? ' checked' : '' ?>></td>
    <td class="actions">
      <form method="post" id="<?= $fid ?>"><?= csrf_field() ?><input type="hidden" name="do" value="idea_save"><input type="hidden" name="id" value="<?= (int) $r['id'] ?>"><button class="btn small" type="submit">Uložit</button></form>
      <form method="post" data-confirm="Smazat nápad „<?= e($r['title']) ?>“?"><?= csrf_field() ?><input type="hidden" name="do" value="idea_delete"><input type="hidden" name="id" value="<?= (int) $r['id'] ?>"><button class="btn small danger" type="submit">Smazat</button></form>
    </td>
  </tr>
  <?php endforeach; ?>
</table></div>

<?php elseif ($tab === 'radio'):
    $rows = db_all('SELECT * FROM radio_stations ORDER BY sort, name'); ?>
<p class="muted">Adresa streamu musí začínat <code>https://</code> (MP3/AAC). Ověřené adresy najdete např. na radio-browser.info.</p>
<div class="table-wrap"><table>
  <tr><th>Název</th><th>Popis</th><th>Stream</th><th>Pořadí</th><th>Aktivní</th><th></th></tr>
  <?php foreach ([...$rows, ['id' => 0, 'name' => '', 'note' => '', 'url' => '', 'sort' => 100, 'active' => 1]] as $r): $fid = 'radio' . (int) $r['id']; ?>
  <tr>
    <td><input form="<?= $fid ?>" type="text" name="name" value="<?= e($r['name']) ?>" maxlength="100" placeholder="Nová stanice" required></td>
    <td><input form="<?= $fid ?>" type="text" name="note" value="<?= e($r['note'] ?? '') ?>" maxlength="150"></td>
    <td><input form="<?= $fid ?>" type="url" name="url" value="<?= e($r['url']) ?>" maxlength="500" placeholder="https://…" required></td>
    <td><input form="<?= $fid ?>" type="number" name="sort" value="<?= (int) $r['sort'] ?>" style="width:5em"></td>
    <td><input form="<?= $fid ?>" type="checkbox" name="active"<?= $r['active'] ? ' checked' : '' ?>></td>
    <td class="actions">
      <form method="post" id="<?= $fid ?>"><?= csrf_field() ?><input type="hidden" name="do" value="radio_save"><input type="hidden" name="id" value="<?= (int) $r['id'] ?>"><button class="btn small" type="submit"><?= $r['id'] ? 'Uložit' : 'Přidat' ?></button></form>
      <?php if ($r['id']): ?>
      <form method="post" data-confirm="Smazat stanici „<?= e($r['name']) ?>“?"><?= csrf_field() ?><input type="hidden" name="do" value="radio_delete"><input type="hidden" name="id" value="<?= (int) $r['id'] ?>"><button class="btn small danger" type="submit">Smazat</button></form>
      <?php endif; ?>
    </td>
  </tr>
  <?php endforeach; ?>
</table></div>

<?php elseif ($tab === 'videos'):
    $rows = db_all('SELECT * FROM video_favorites ORDER BY sort, title'); ?>
<p class="muted">Videa, která se ukážou v sekci Videa ještě před hledáním. Stačí vložit odkaz z YouTube.</p>
<div class="table-wrap"><table>
  <tr><th>Název</th><th>Odkaz nebo ID</th><th>Pořadí</th><th></th></tr>
  <?php foreach ([...$rows, ['id' => 0, 'title' => '', 'youtube' => '', 'sort' => 100]] as $r): $fid = 'video' . (int) $r['id']; ?>
  <tr>
    <td><input form="<?= $fid ?>" type="text" name="title" value="<?= e($r['title']) ?>" maxlength="150" placeholder="Nové video" required></td>
    <td><input form="<?= $fid ?>" type="text" name="youtube" value="<?= e($r['youtube']) ?>" placeholder="https://www.youtube.com/watch?v=…" required></td>
    <td><input form="<?= $fid ?>" type="number" name="sort" value="<?= (int) $r['sort'] ?>" style="width:5em"></td>
    <td class="actions">
      <form method="post" id="<?= $fid ?>"><?= csrf_field() ?><input type="hidden" name="do" value="video_save"><input type="hidden" name="id" value="<?= (int) $r['id'] ?>"><button class="btn small" type="submit"><?= $r['id'] ? 'Uložit' : 'Přidat' ?></button></form>
      <?php if ($r['id']): ?>
      <form method="post" data-confirm="Smazat video?"><?= csrf_field() ?><input type="hidden" name="do" value="video_delete"><input type="hidden" name="id" value="<?= (int) $r['id'] ?>"><button class="btn small danger" type="submit">Smazat</button></form>
      <?php endif; ?>
    </td>
  </tr>
  <?php endforeach; ?>
</table></div>

<?php else:
    $bg = storage_path('backgrounds/background.jpg'); ?>
<p class="muted">Fotka za mléčným sklem na tabletu (např. krajina nebo zahrada). Nejlépe na šířku, klidná, bez textu.
  Bez vlastní fotky se použije výchozí zelená krajina.</p>
<div class="card">
  <p><?= is_file($bg) ? 'Vlastní pozadí je nahrané (' . e(format_dt(date('Y-m-d H:i:s', (int) filemtime($bg)))) . ').' : 'Používá se výchozí pozadí.' ?></p>
  <form method="post" enctype="multipart/form-data" class="actions">
    <?= csrf_field() ?><input type="hidden" name="do" value="bg_upload">
    <input type="file" name="image" accept="image/jpeg,image/png,image/webp" required>
    <button class="btn" type="submit">Nahrát</button>
  </form>
  <?php if (is_file($bg)): ?>
  <form method="post" data-confirm="Odstranit vlastní pozadí?" style="margin-top:12px">
    <?= csrf_field() ?><input type="hidden" name="do" value="bg_delete">
    <button class="btn small danger" type="submit">Vrátit výchozí</button>
  </form>
  <?php endif; ?>
</div>
<?php endif;
admin_footer();
