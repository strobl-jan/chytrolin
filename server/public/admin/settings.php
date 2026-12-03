<?php
/** Admin: nastavení (přepisuje výchozí hodnoty z config.php). */
declare(strict_types=1);
require __DIR__ . '/../../src/bootstrap.php';
$admin = require_admin();

$errors = [];
$values = [];
foreach (EDITABLE_SETTINGS as $key => [$label, $type]) {
    $v = setting($key);
    $values[$key] = match ($type) {
        'phrases' => implode("\n", (array) $v),
        'bool' => $v ? '1' : '',
        'ms' => (string) ($v ?: 1500),
        default => (string) $v,
    };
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
    <?php if ($type === 'bool'): ?>
      <input type="hidden" name="<?= e($key) ?>" value="">
      <label class="check"><input type="checkbox" name="<?= e($key) ?>" value="1"<?= $values[$key] ? ' checked' : '' ?>> zapnuto</label>
    <?php elseif ($type === 'phrases'): ?>
      <textarea id="<?= e($key) ?>" name="<?= e($key) ?>" rows="3"><?= e($values[$key]) ?></textarea>
    <?php else: ?>
      <input type="text" id="<?= e($key) ?>" name="<?= e($key) ?>" value="<?= e($values[$key]) ?>">
    <?php endif; ?>
    <?= field_error($errors, $key) ?>
  <?php endforeach; ?>
  <p class="hint">Oslovení ladíte na tabletu na <a href="/wake-test.html">/wake-test.html</a> – zkuste ho z místa, kde máma obvykle stojí.
    Když nereaguje z dálky: zesílení 2–3, případně jistotu 0,5. Když se spouští sám od televize: jistotu zpět na 0,6–0,7. Když Chytrolín skáče do řeči, prodlužte pauzu (např. 2000);
    když po dotazu zbytečně dlouho čeká, zkraťte ji. Souřadnice určují předpověď počasí a domov na radaru.</p>
  <div class="form-actions"><button class="btn" type="submit">Uložit</button></div>
</form>
<?php admin_footer();
