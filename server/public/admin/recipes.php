<?php
/** Admin: recepty – seznam, přidání, úprava, fotka, smazání. */
declare(strict_types=1);
require __DIR__ . '/../../src/bootstrap.php';
$admin = require_admin();

$action = (string) ($_GET['action'] ?? 'list');
$id = (int) ($_GET['id'] ?? 0);
$errors = [];
$form = null;

if (request_method() === 'POST') {
    csrf_verify();
    $do = (string) ($_POST['do'] ?? 'save');
    if ($do === 'import_photo') {
        // Import z fotky papírového receptu přes Gemini → koncept k úpravě
        $f = $_FILES['photo'] ?? null;
        $info = $f && ($f['error'] ?? 1) === UPLOAD_ERR_OK ? @getimagesize($f['tmp_name']) : false;
        if (!$info || !in_array($info['mime'], ['image/jpeg', 'image/png', 'image/webp'], true)) {
            flash('error', 'Nahrajte fotku receptu (JPG, PNG nebo WebP).');
            redirect('/admin/recipes.php?action=import');
        }
        set_time_limit(120);
        $res = assistant_recipe_from_photo($f['tmp_name'], $info['mime']);
        if (isset($res['error'])) {
            flash('error', $res['error']);
            redirect('/admin/recipes.php?action=import');
        }
        $j = $res['data'];
        [$data, $errors] = recipe_validate([
            'title' => $j['title'] ?? 'Recept z fotky',
            'ingredients' => implode("\n", array_map('strval', (array) ($j['ingredients'] ?? []))),
            'steps' => array_map('strval', (array) ($j['steps'] ?? [])) ?: ['(doplňte postup)'],
            'servings' => $j['servings'] ?? '',
            'minutes' => $j['minutes'] ?? null,
            'status' => 'draft',
        ]);
        $newId = recipe_save($data, null, 'photo');
        flash('ok', 'Recept načten z fotky jako koncept. Zkontrolujte ho a přepněte na „Zobrazit na tabletu“.');
        redirect('/admin/recipes.php?action=edit&id=' . $newId);
    }
    if ($do === 'delete') {
        recipe_delete((int) $_POST['id']);
        flash('ok', 'Recept smazán.');
        redirect('/admin/recipes.php');
    }
    if ($do === 'remove_photo' && $id) {
        $r = db_one('SELECT photo FROM recipes WHERE id = ?', [$id]);
        if ($r && $r['photo']) {
            recipe_photo_remove((string) $r['photo']);
            db_query('UPDATE recipes SET photo = NULL WHERE id = ?', [$id]);
        }
        flash('ok', 'Fotka odebrána.');
        redirect('/admin/recipes.php?action=edit&id=' . $id);
    }
    $form = $_POST;
    [$data, $errors] = recipe_validate($_POST);
    if (!$errors) {
        $savedId = recipe_save($data, $id ?: null);
        $photo = $_FILES['photo'] ?? null;
        if ($photo && ($photo['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $err = recipe_photo_store($savedId, $photo);
            if ($err) {
                flash('error', 'Recept uložen, ale fotka ne: ' . $err);
                redirect('/admin/recipes.php?action=edit&id=' . $savedId);
            }
        }
        flash('ok', 'Recept uložen.');
        redirect('/admin/recipes.php');
    }
    $action = $id ? 'edit' : 'new';
}

$recipe = null;
if ($action === 'edit') {
    $recipe = recipe_get($id);
    if (!$recipe) {
        flash('error', 'Recept nenalezen.');
        redirect('/admin/recipes.php');
    }
    $form ??= [
        'title'       => $recipe['title'],
        'category_id' => $recipe['category_id'],
        'ingredients' => $recipe['ingredients'],
        'steps'       => implode("\n", $recipe['steps']),
        'minutes'     => $recipe['minutes'],
        'servings'    => $recipe['servings'],
        'note'        => $recipe['note'],
        'status'      => $recipe['status'],
    ];
}
$form ??= ['status' => 'published'];
$categories = recipe_categories();

admin_header('Recepty', $admin);

if ($action === 'import'):
?>
<h1>Recept z fotky</h1>
<form method="post" enctype="multipart/form-data" class="card">
  <?= csrf_field() ?><input type="hidden" name="do" value="import_photo">
  <p>Vyfoťte papírový recept (i rukou psaný). Gemini ho přepíše na název, suroviny a kroky
  a uloží jako <strong>koncept</strong> – na tabletu se objeví, až ho zkontrolujete a zveřejníte.</p>
  <label for="photo">Fotka receptu</label>
  <input type="file" id="photo" name="photo" accept="image/jpeg,image/png,image/webp" required>
  <div class="hint">Zpracování trvá obvykle 10–30 sekund. <?= gemini_enabled() ? '' : '<strong>Pozor: v config.php chybí GEMINI_API_KEY.</strong>' ?></div>
  <div class="form-actions"><button class="btn" type="submit">Načíst recept</button>
    <a class="btn secondary" href="/admin/recipes.php">Zpět</a></div>
</form>
<?php elseif ($action === 'new' || $action === 'edit'):
    $f = static fn (string $k) => e($form[$k] ?? '');
?>
<h1><?= $action === 'edit' ? 'Upravit recept' : 'Nový recept' ?></h1>
<form method="post" enctype="multipart/form-data" class="card">
  <?= csrf_field() ?>
  <label for="title">Název</label>
  <input type="text" id="title" name="title" value="<?= $f('title') ?>" maxlength="150" required>
  <?= field_error($errors, 'title') ?>

  <div class="row">
    <div>
      <label for="category_id">Kategorie</label>
      <select id="category_id" name="category_id">
        <option value="">—</option>
        <?php foreach ($categories as $c): ?>
          <option value="<?= (int) $c['id'] ?>" <?= (int) ($form['category_id'] ?? 0) === (int) $c['id'] ? 'selected' : '' ?>><?= e($c['name']) ?></option>
        <?php endforeach; ?>
      </select>
    </div>
    <div>
      <label for="minutes">Doba přípravy (min)</label>
      <input type="number" id="minutes" name="minutes" min="1" value="<?= $f('minutes') ?>">
    </div>
    <div>
      <label for="servings">Porce</label>
      <input type="text" id="servings" name="servings" maxlength="40" value="<?= $f('servings') ?>" placeholder="např. 4 osoby">
    </div>
    <div>
      <label for="status">Stav</label>
      <select id="status" name="status">
        <option value="published">Zobrazit na tabletu</option>
        <option value="draft" <?= ($form['status'] ?? '') === 'draft' ? 'selected' : '' ?>>Koncept (skrytý)</option>
      </select>
    </div>
  </div>

  <label for="ingredients">Suroviny</label>
  <textarea id="ingredients" name="ingredients" rows="8"><?= $f('ingredients') ?></textarea>
  <div class="hint">Každá surovina na nový řádek, např. „500 g hladké mouky“.</div>

  <label for="steps">Postup</label>
  <textarea id="steps" name="steps" rows="10"><?= $f('steps') ?></textarea>
  <div class="hint">Každý krok na nový řádek – ve vařicím režimu bude každý řádek jedna obrazovka.</div>
  <?= field_error($errors, 'steps') ?>

  <label for="note">Poznámka</label>
  <textarea id="note" name="note" rows="2"><?= $f('note') ?></textarea>

  <label for="photo">Fotka <span class="muted">(JPG, PNG nebo WebP; zmenší se automaticky)</span></label>
  <?php if ($recipe && $recipe['photo']): ?>
    <p><img class="thumb" src="<?= e(recipe_photo_url((int) $recipe['id'], 'thumb', (string) $recipe['photo'])) ?>" alt=""></p>
  <?php endif; ?>
  <input type="file" id="photo" name="photo" accept="image/jpeg,image/png,image/webp">

  <div class="form-actions">
    <button class="btn" type="submit">Uložit</button>
    <a class="btn secondary" href="/admin/recipes.php">Zrušit</a>
  </div>
</form>
<?php if ($action === 'edit'): ?>
<div class="actions">
  <?php if ($recipe['photo']): ?>
  <form method="post" action="/admin/recipes.php?action=edit&id=<?= $id ?>" class="inline">
    <?= csrf_field() ?><input type="hidden" name="do" value="remove_photo">
    <button class="btn secondary" type="submit">Odebrat fotku</button>
  </form>
  <?php endif; ?>
  <form method="post" class="inline" data-confirm="Opravdu smazat tento recept?">
    <?= csrf_field() ?><input type="hidden" name="do" value="delete"><input type="hidden" name="id" value="<?= $id ?>">
    <button class="btn danger" type="submit">Smazat recept</button>
  </form>
</div>
<?php endif; ?>

<?php else:
    $q = trim((string) ($_GET['q'] ?? ''));
    $list = recipes_list($q, null, max(1, (int) ($_GET['page'] ?? 1)), 50, true);
?>
<h1>Recepty</h1>
<form class="filters" method="get">
  <a class="btn" href="/admin/recipes.php?action=new">+ Nový recept</a>
  <a class="btn secondary" href="/admin/recipes.php?action=import">Z fotky</a>
  <input type="search" name="q" value="<?= e($q) ?>" placeholder="Hledat…">
  <button class="btn secondary" type="submit">Hledat</button>
</form>
<p class="muted">Nadiktované recepty (z tabletu) a recepty z fotky se ukládají jako koncepty – zveřejněte je po kontrole.</p>
<?php if (!$list['items']): ?>
  <p class="muted">Žádné recepty.</p>
<?php else: ?>
<div class="table-wrap"><table>
  <tr><th></th><th>Název</th><th>Kategorie</th><th>Stav</th><th></th></tr>
  <?php foreach ($list['items'] as $r): ?>
  <tr>
    <td><?= $r['photo'] ? '<img class="thumb" src="' . e($r['photo']) . '" alt="">' : '' ?></td>
    <td><?= e($r['title']) ?></td>
    <td><?= e($r['category'] ?? '—') ?></td>
    <td><?= $r['status'] === 'draft' ? '<span class="badge warn">koncept</span>' : '<span class="badge">na tabletu</span>' ?></td>
    <td><a href="/admin/recipes.php?action=edit&id=<?= $r['id'] ?>">Upravit</a></td>
  </tr>
  <?php endforeach; ?>
</table></div>
<?php if ($list['pages'] > 1): ?>
  <p class="actions">
  <?php for ($p = 1; $p <= $list['pages']; $p++): ?>
    <a class="btn small <?= $p === $list['page'] ? '' : 'secondary' ?>" href="?q=<?= e(urlencode($q)) ?>&page=<?= $p ?>"><?= $p ?></a>
  <?php endfor; ?>
  </p>
<?php endif; ?>
<?php endif; ?>
<?php endif;
admin_footer();
