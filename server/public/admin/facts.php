<?php
/** Admin: zajímavosti a poučky – Chytrolín každý den jednu řekne v ranním pozdravu, jsou i na domovské obrazovce. */
declare(strict_types=1);
require __DIR__ . '/../../src/bootstrap.php';
$admin = require_admin();

if (request_method() === 'POST') {
    csrf_verify();
    $do = (string) ($_POST['do'] ?? '');
    $id = (int) ($_POST['id'] ?? 0);
    $text = trim(preg_replace('/\s+/u', ' ', (string) ($_POST['text'] ?? '')) ?? '');
    $category = (string) ($_POST['category'] ?? '');
    if (in_array($do, ['add', 'edit'], true)) {
        if ($text === '' || mb_strlen($text) > FACT_MAX_LEN || !isset(FACT_CATEGORIES[$category])) {
            flash('error', 'Vyplňte text (nejvýš ' . FACT_MAX_LEN . ' znaků) a téma.');
            redirect('/admin/facts.php');
        }
        if ($do === 'add') {
            db_query('INSERT INTO facts (category, text, created_at) VALUES (?, ?, ?)', [$category, $text, db_datetime(now())]);
            // ať se nová zajímavost brzy dostane na řadu
            db_query('UPDATE facts SET shown_count = (SELECT m FROM (SELECT COALESCE(MIN(shown_count), 0) AS m FROM facts WHERE active = 1) t) WHERE id = ?',
                [(int) db()->lastInsertId()]);
            flash('ok', 'Přidáno.');
        } else {
            db_query('UPDATE facts SET category = ?, text = ? WHERE id = ?', [$category, $text, $id]);
            flash('ok', 'Uloženo.');
        }
    } elseif ($do === 'toggle') {
        db_query('UPDATE facts SET active = 1 - active WHERE id = ?', [$id]);
        flash('ok', 'Uloženo.');
    } elseif ($do === 'delete') {
        db_query('DELETE FROM facts WHERE id = ?', [$id]);
        flash('ok', 'Smazáno.');
    }
    redirect('/admin/facts.php' . (isset($_POST['cat']) && $_POST['cat'] !== '' ? '?cat=' . urlencode((string) $_POST['cat']) : ''));
}

$cat = isset($_GET['cat'], FACT_CATEGORIES[$_GET['cat']]) ? (string) $_GET['cat'] : '';
$facts = $cat
    ? db_all('SELECT * FROM facts WHERE category = ? ORDER BY id DESC', [$cat])
    : db_all('SELECT * FROM facts ORDER BY id DESC');
$counts = [];
foreach (db_all('SELECT category, COUNT(*) AS n FROM facts GROUP BY category') as $r) {
    $counts[$r['category']] = (int) $r['n'];
}
$today = setting('FACT_OF_DAY');
$todayId = is_array($today) && ($today['date'] ?? '') === now()->format('Y-m-d') ? (int) $today['id'] : 0;
$options = static function (string $selected): string {
    $out = '';
    foreach (FACT_CATEGORIES as $k => $label) {
        $out .= '<option value="' . e($k) . '"' . ($k === $selected ? ' selected' : '') . '>' . e($label) . '</option>';
    }
    return $out;
};
admin_header('Zajímavosti', $admin);
?>
<h1>Zajímavosti a poučky</h1>
<div class="card">
  Každý den jednu z nich Chytrolín řekne mámě v ranním pozdravu a je na domovské obrazovce. Vybírá se náhodně z těch,
  které zazněly nejméně, takže se neopakují, dokud se nevystřídají všechny. Máma si o další může říct i hlasem
  („Chytrolíne, řekni mi zajímavost o zvířatech“). Pište krátce (1–3 věty), čte se to nahlas.
</div>

<form method="post" class="card">
  <h2>Nová zajímavost</h2>
  <?= csrf_field() ?><input type="hidden" name="do" value="add"><input type="hidden" name="cat" value="<?= e($cat) ?>">
  <label for="category">Téma</label>
  <select id="category" name="category"><?= $options($cat ?: 'priroda') ?></select>
  <label for="text">Text</label>
  <textarea id="text" name="text" rows="3" maxlength="<?= FACT_MAX_LEN ?>" required></textarea>
  <div class="form-actions"><button class="btn" type="submit">Přidat</button></div>
</form>

<p>
  <a href="/admin/facts.php"<?= $cat === '' ? ' class="badge"' : '' ?>>Vše (<?= array_sum($counts) ?>)</a>
  <?php foreach (FACT_CATEGORIES as $k => $label): ?>
    · <a href="/admin/facts.php?cat=<?= e($k) ?>"<?= $cat === $k ? ' class="badge"' : '' ?>><?= e($label) ?> (<?= $counts[$k] ?? 0 ?>)</a>
  <?php endforeach; ?>
</p>

<div class="table-wrap"><table>
  <tr><th>Téma</th><th>Text</th><th>Zaznělo</th><th></th></tr>
  <?php foreach ($facts as $f): $fid = 'f' . (int) $f['id']; ?>
  <tr<?= $f['active'] ? '' : ' class="muted"' ?>>
    <td><select form="<?= $fid ?>" name="category"><?= $options($f['category']) ?></select>
      <?= (int) $f['id'] === $todayId ? '<br><span class="badge">dnešní</span>' : '' ?></td>
    <td><textarea form="<?= $fid ?>" name="text" rows="3" maxlength="<?= FACT_MAX_LEN ?>" style="min-width:28em"><?= e($f['text']) ?></textarea></td>
    <td class="muted"><?= (int) $f['shown_count'] ?>×<?= $f['last_shown_on'] ? '<br>' . e($f['last_shown_on']) : '' ?></td>
    <td class="actions">
      <form method="post" id="<?= $fid ?>"><?= csrf_field() ?><input type="hidden" name="do" value="edit"><input type="hidden" name="id" value="<?= (int) $f['id'] ?>"><input type="hidden" name="cat" value="<?= e($cat) ?>"><button class="btn small" type="submit">Uložit</button></form>
      <form method="post"><?= csrf_field() ?><input type="hidden" name="do" value="toggle"><input type="hidden" name="id" value="<?= (int) $f['id'] ?>"><input type="hidden" name="cat" value="<?= e($cat) ?>"><button class="btn small secondary" type="submit"><?= $f['active'] ? 'Vypnout' : 'Zapnout' ?></button></form>
      <form method="post" data-confirm="Smazat tuto zajímavost?"><?= csrf_field() ?><input type="hidden" name="do" value="delete"><input type="hidden" name="id" value="<?= (int) $f['id'] ?>"><input type="hidden" name="cat" value="<?= e($cat) ?>"><button class="btn small danger" type="submit">Smazat</button></form>
    </td>
  </tr>
  <?php endforeach; ?>
  <?php if (!$facts): ?><tr><td colspan="4" class="muted">Zatím nic.</td></tr><?php endif; ?>
</table></div>
<?php admin_footer();
