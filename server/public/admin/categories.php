<?php
/** Admin: kategorie receptů. */
declare(strict_types=1);
require __DIR__ . '/../../src/bootstrap.php';
$admin = require_admin();

if (request_method() === 'POST') {
    csrf_verify();
    $do = (string) ($_POST['do'] ?? '');
    $name = trim((string) ($_POST['name'] ?? ''));
    $sort = (int) ($_POST['sort'] ?? 0);
    try {
        if ($do === 'add' && $name !== '') {
            db_query('INSERT INTO recipe_categories (name, sort) VALUES (?, ?)', [mb_substr($name, 0, 80), $sort]);
            flash('ok', 'Kategorie přidána.');
        } elseif ($do === 'save' && $name !== '') {
            db_query('UPDATE recipe_categories SET name = ?, sort = ? WHERE id = ?', [mb_substr($name, 0, 80), $sort, (int) $_POST['id']]);
            flash('ok', 'Kategorie uložena.');
        } elseif ($do === 'delete') {
            db_query('DELETE FROM recipe_categories WHERE id = ?', [(int) $_POST['id']]);
            flash('ok', 'Kategorie smazána (recepty v ní zůstaly bez kategorie).');
        }
    } catch (PDOException $e) {
        flash('error', $e->getCode() === '23000' ? 'Kategorie s tímto názvem už existuje.' : 'Uložení se nepovedlo.');
    }
    redirect('/admin/categories.php');
}

$rows = db_all('SELECT c.*, (SELECT COUNT(*) FROM recipes r WHERE r.category_id = c.id) AS n FROM recipe_categories c ORDER BY sort, name');
admin_header('Kategorie', $admin);
?>
<h1>Kategorie receptů</h1>
<div class="table-wrap"><table>
  <tr><th>Název</th><th>Pořadí</th><th>Receptů</th><th></th></tr>
  <?php foreach ($rows as $c): ?>
  <tr>
    <td colspan="2">
      <form method="post" class="actions">
        <?= csrf_field() ?><input type="hidden" name="do" value="save"><input type="hidden" name="id" value="<?= (int) $c['id'] ?>">
        <input type="text" name="name" value="<?= e($c['name']) ?>" maxlength="80" required>
        <input type="number" name="sort" value="<?= (int) $c['sort'] ?>">
        <button class="btn small" type="submit">Uložit</button>
      </form>
    </td>
    <td><?= (int) $c['n'] ?></td>
    <td>
      <form method="post" data-confirm="Smazat kategorii „<?= e($c['name']) ?>“?">
        <?= csrf_field() ?><input type="hidden" name="do" value="delete"><input type="hidden" name="id" value="<?= (int) $c['id'] ?>">
        <button class="btn small danger" type="submit">Smazat</button>
      </form>
    </td>
  </tr>
  <?php endforeach; ?>
</table></div>
<h2>Nová kategorie</h2>
<form method="post" class="card actions">
  <?= csrf_field() ?><input type="hidden" name="do" value="add">
  <input type="text" name="name" placeholder="Název" maxlength="80" required>
  <input type="number" name="sort" value="100" title="Pořadí">
  <button class="btn" type="submit">Přidat</button>
</form>
<?php admin_footer();
