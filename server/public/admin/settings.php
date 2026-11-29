<?php
/** Admin: nastavení (přepisuje výchozí hodnoty z config.php). */
declare(strict_types=1);
require __DIR__ . '/../../src/bootstrap.php';
$admin = require_admin();

$errors = [];
$values = [];
foreach (EDITABLE_SETTINGS as $key => [$label, $type]) {
    $v = setting($key);
    $values[$key] = $type === 'phrases' ? implode("\n", (array) $v) : (string) $v;
}

if (request_method() === 'POST') {
    csrf_verify();
    $parsed = [];
    foreach (EDITABLE_SETTINGS as $key => $_) {
        $values[$key] = (string) ($_POST[$key] ?? '');
        [$val, $err] = setting_parse($key, $values[$key]);
        $err ? $errors[$key] = $err : $parsed[$key] = $val;
    }
    if (!$errors) {
        foreach ($parsed as $key => $val) {
            setting_save($key, $val);
        }
        db_query("UPDATE devices SET pending_action = 'reload'"); // tablety si načtou nové nastavení
        flash('ok', 'Nastavení uloženo. Tablety se obnoví do 5 minut.');
        redirect('/admin/settings.php');
    }
}

admin_header('Nastavení', $admin);
?>
<h1>Nastavení</h1>
<form method="post" class="card">
  <?= csrf_field() ?>
  <?php foreach (EDITABLE_SETTINGS as $key => [$label, $type]): ?>
    <label for="<?= e($key) ?>"><?= e($label) ?></label>
    <?php if ($type === 'phrases'): ?>
      <textarea id="<?= e($key) ?>" name="<?= e($key) ?>" rows="3"><?= e($values[$key]) ?></textarea>
    <?php else: ?>
      <input type="text" id="<?= e($key) ?>" name="<?= e($key) ?>" value="<?= e($values[$key]) ?>">
    <?php endif; ?>
    <?= field_error($errors, $key) ?>
  <?php endforeach; ?>
  <p class="hint">Oslovení a práh se použijí ve fázi 3 (detekce „Hej Chytrolíne“). Souřadnice určují předpověď počasí.</p>
  <div class="form-actions"><button class="btn" type="submit">Uložit</button></div>
</form>
<?php admin_footer();
