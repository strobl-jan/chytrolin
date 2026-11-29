<?php
/** Admin: kalendář – seznam, přidání, úprava, smazání událostí. */
declare(strict_types=1);
require __DIR__ . '/../../src/bootstrap.php';
$admin = require_admin();

$action = (string) ($_GET['action'] ?? 'list');
$id = (int) ($_GET['id'] ?? 0);
$errors = [];
$form = null;

if (request_method() === 'POST') {
    csrf_verify();
    if (($_POST['do'] ?? '') === 'delete') {
        event_delete((int) $_POST['id']);
        flash('ok', 'Událost smazána.');
        redirect('/admin/events.php');
    }
    $form = $_POST;
    [$data, $errors] = event_validate($_POST);
    if (!$errors) {
        if ($id) {
            event_update($id, $data);
            flash('ok', 'Událost uložena.');
        } else {
            event_create($data, 'admin');
            flash('ok', 'Událost přidána.');
        }
        redirect('/admin/events.php');
    }
    $action = $id ? 'edit' : 'new';
}

/** Hodnoty pro formulář z řádku DB. */
function event_form_values(array $e): array
{
    $s = new DateTimeImmutable($e['starts_at']);
    $end = $e['ends_at'] ? new DateTimeImmutable($e['ends_at']) : null;
    return [
        'title'          => $e['title'],
        'note'           => $e['note'],
        'start_date'     => $s->format('Y-m-d'),
        'start_time'     => $e['all_day'] ? '' : $s->format('H:i'),
        'end_date'       => $end && $end->format('Y-m-d') !== $s->format('Y-m-d') ? $end->format('Y-m-d') : '',
        'end_time'       => $end && !$e['all_day'] ? $end->format('H:i') : '',
        'all_day'        => $e['all_day'],
        'recurrence'     => $e['recurrence'],
        'remind_minutes' => $e['remind_minutes'] ?? '',
    ];
}

if ($action === 'edit' && !$form) {
    $event = event_get($id);
    if (!$event) {
        flash('error', 'Událost nenalezena.');
        redirect('/admin/events.php');
    }
    $form = event_form_values($event);
}
if ($action === 'new' && !$form) {
    $form = ['start_date' => date('Y-m-d'), 'start_time' => '10:00', 'remind_minutes' => '60', 'recurrence' => 'none'];
}

const REMIND_OPTIONS = [
    ''     => 'Nepřipomínat',
    '0'    => 'V čase začátku (celodenní: v 8:00)',
    '15'   => '15 minut předem',
    '30'   => '30 minut předem',
    '60'   => '1 hodinu předem',
    '120'  => '2 hodiny předem',
    '1440' => '1 den předem',
    '2880' => '2 dny předem',
    '10080' => 'Týden předem',
];

admin_header('Kalendář', $admin);

if ($action === 'new' || $action === 'edit'):
    $f = static fn (string $k) => e($form[$k] ?? '');
    $remind = (string) ($form['remind_minutes'] ?? '');
?>
<h1><?= $action === 'edit' ? 'Upravit událost' : 'Nová událost' ?></h1>
<form method="post" class="card">
  <?= csrf_field() ?>
  <label for="title">Název</label>
  <input type="text" id="title" name="title" value="<?= $f('title') ?>" maxlength="150" required>
  <?= field_error($errors, 'title') ?>

  <label class="check"><input type="checkbox" id="all_day" name="all_day" value="1" <?= !empty($form['all_day']) ? 'checked' : '' ?>> Celý den</label>

  <div class="row">
    <div>
      <label for="start_date">Den</label>
      <input type="date" id="start_date" name="start_date" value="<?= $f('start_date') ?>" required>
      <?= field_error($errors, 'start_date') ?>
    </div>
    <div data-timed>
      <label for="start_time">Začátek</label>
      <input type="time" id="start_time" name="start_time" value="<?= $f('start_time') ?>">
      <?= field_error($errors, 'start_time') ?>
    </div>
    <div>
      <label for="end_date">Konec – den <span class="muted">(nepovinné)</span></label>
      <input type="date" id="end_date" name="end_date" value="<?= $f('end_date') ?>">
      <?= field_error($errors, 'end_date') ?>
    </div>
    <div data-timed>
      <label for="end_time">Konec – čas <span class="muted">(nepovinné)</span></label>
      <input type="time" id="end_time" name="end_time" value="<?= $f('end_time') ?>">
      <?= field_error($errors, 'end_time') ?>
    </div>
  </div>

  <div class="row">
    <div>
      <label for="recurrence">Opakování</label>
      <select id="recurrence" name="recurrence">
        <option value="none">Neopakovat</option>
        <option value="yearly" <?= ($form['recurrence'] ?? '') === 'yearly' ? 'selected' : '' ?>>Každý rok (narozeniny, výročí)</option>
      </select>
    </div>
    <div>
      <label for="remind_minutes">Připomenutí na tabletu</label>
      <select id="remind_minutes" name="remind_minutes">
        <?php foreach (REMIND_OPTIONS as $val => $label): ?>
          <option value="<?= e($val) ?>" <?= $remind === (string) $val ? 'selected' : '' ?>><?= e($label) ?></option>
        <?php endforeach; ?>
        <?php if (!array_key_exists($remind, REMIND_OPTIONS)): ?>
          <option value="<?= e($remind) ?>" selected><?= e($remind) ?> minut předem</option>
        <?php endif; ?>
      </select>
      <?= field_error($errors, 'remind_minutes') ?>
      <div class="hint">U celodenních událostí se připomínka počítá od 8:00 daného dne.</div>
    </div>
  </div>

  <label for="note">Poznámka <span class="muted">(zobrazí se a přečte u připomínky)</span></label>
  <textarea id="note" name="note" rows="3"><?= $f('note') ?></textarea>
  <?= field_error($errors, 'note') ?>

  <div class="form-actions">
    <button class="btn" type="submit">Uložit</button>
    <a class="btn secondary" href="/admin/events.php">Zrušit</a>
  </div>
</form>
<?php if ($action === 'edit'): ?>
<form method="post" data-confirm="Opravdu smazat tuto událost?">
  <?= csrf_field() ?>
  <input type="hidden" name="do" value="delete">
  <input type="hidden" name="id" value="<?= $id ?>">
  <button class="btn danger" type="submit">Smazat událost</button>
</form>
<?php endif; ?>

<?php else:
    $show = ($_GET['show'] ?? 'upcoming') === 'all' ? 'all' : 'upcoming';
    $rows = $show === 'all'
        ? db_all('SELECT * FROM events ORDER BY starts_at DESC')
        : db_all("SELECT * FROM events WHERE recurrence = 'yearly' OR COALESCE(ends_at, starts_at) >= ? ORDER BY recurrence = 'yearly', starts_at",
            [db_datetime(now()->setTime(0, 0))]);
?>
<h1>Kalendář</h1>
<div class="filters">
  <a class="btn" href="/admin/events.php?action=new">+ Nová událost</a>
  <a class="btn secondary" href="/admin/events.php?show=upcoming"<?= $show === 'upcoming' ? ' aria-current="page"' : '' ?>>Nadcházející a roční</a>
  <a class="btn secondary" href="/admin/events.php?show=all"<?= $show === 'all' ? ' aria-current="page"' : '' ?>>Všechny</a>
</div>
<?php if (!$rows): ?>
  <p class="muted">Žádné události.</p>
<?php else: ?>
<div class="table-wrap"><table>
  <tr><th>Kdy</th><th>Název</th><th>Opakování</th><th>Připomínka</th><th>Zdroj</th><th></th></tr>
  <?php foreach ($rows as $r):
      $s = new DateTimeImmutable($r['starts_at']);
      $end = $r['ends_at'] ? new DateTimeImmutable($r['ends_at']) : null; ?>
  <tr>
    <td><?= e($s->format('j. n. Y')) ?> <span class="muted"><?= e(event_time_text((bool) $r['all_day'], $s, $end)) ?></span></td>
    <td><?= e($r['title']) ?></td>
    <td><?= $r['recurrence'] === 'yearly' ? '<span class="badge">každý rok</span>' : '' ?></td>
    <td><?= $r['remind_minutes'] === null ? '<span class="muted">—</span>' : e(REMIND_OPTIONS[(string) $r['remind_minutes']] ?? $r['remind_minutes'] . ' min') ?></td>
    <td class="muted"><?= e(['admin' => 'admin', 'tablet' => 'tablet', 'assistant' => 'hlasem'][$r['source']] ?? $r['source']) ?></td>
    <td><a href="/admin/events.php?action=edit&id=<?= (int) $r['id'] ?>">Upravit</a></td>
  </tr>
  <?php endforeach; ?>
</table></div>
<?php endif; ?>
<?php endif;
admin_footer();
