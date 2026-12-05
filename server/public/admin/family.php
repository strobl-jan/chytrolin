<?php
/** Admin: rodina – účty do rodinné appky v mobilu (/rodina/), oprávnění, přehled zpráv. */
declare(strict_types=1);
require __DIR__ . '/../../src/bootstrap.php';
$admin = require_admin();

$errors = [];
if (request_method() === 'POST') {
    csrf_verify();
    $do = (string) ($_POST['do'] ?? '');
    $id = (int) ($_POST['id'] ?? 0);
    $perms = static fn () => array_map(static fn ($k) => isset($_POST[$k]) ? 1 : 0, array_keys(FAMILY_PERMISSIONS));
    if ($do === 'add' || $do === 'password') {
        $password = (string) ($_POST['password'] ?? '');
        if (mb_strlen($password) < 8) {
            $errors['password'] = 'Heslo musí mít aspoň 8 znaků.';
        }
    }
    if ($do === 'add') {
        $name = trim((string) ($_POST['name'] ?? ''));
        $username = mb_strtolower(trim((string) ($_POST['username'] ?? '')));
        if ($name === '' || mb_strlen($name) > 60) {
            $errors['name'] = 'Napište jméno (tak ho uvidí máma, např. „Jan“).';
        }
        if (!preg_match('/^[a-z0-9._-]{3,60}$/', $username)) {
            $errors['username'] = 'Přihlašovací jméno: 3–60 znaků, malá písmena bez diakritiky, číslice, tečka, pomlčka.';
        } elseif (db_one('SELECT 1 FROM family_users WHERE username = ?', [$username])) {
            $errors['username'] = 'Tohle přihlašovací jméno už existuje.';
        }
        if (!$errors) {
            $cols = implode(', ', array_keys(FAMILY_PERMISSIONS));
            $marks = implode(', ', array_fill(0, count(FAMILY_PERMISSIONS), '?'));
            db_query("INSERT INTO family_users (name, username, password_hash, $cols, created_at) VALUES (?, ?, ?, $marks, ?)",
                [$name, $username, password_hash((string) $_POST['password'], PASSWORD_DEFAULT), ...$perms(), db_datetime(now())]);
            flash('ok', "Účet „{$name}“ je založený. Pošlete mu adresu " . family_app_url() . ' a přihlašovací údaje.');
            redirect('/admin/family.php');
        }
    } elseif ($do === 'perms') {
        $set = implode(' = ?, ', array_keys(FAMILY_PERMISSIONS)) . ' = ?';
        db_query("UPDATE family_users SET $set, active = ? WHERE id = ?",
            [...$perms(), isset($_POST['active']) ? 1 : 0, $id]);
        if (!isset($_POST['active'])) {
            db_query('DELETE FROM family_sessions WHERE user_id = ?', [$id]);
        }
        flash('ok', 'Uloženo.');
        redirect('/admin/family.php');
    } elseif ($do === 'password' && !$errors) {
        db_query('UPDATE family_users SET password_hash = ? WHERE id = ?', [password_hash((string) $_POST['password'], PASSWORD_DEFAULT), $id]);
        db_query('DELETE FROM family_sessions WHERE user_id = ?', [$id]);
        flash('ok', 'Heslo změněno, účet je všude odhlášený.');
        redirect('/admin/family.php');
    } elseif ($do === 'logout') {
        db_query('DELETE FROM family_sessions WHERE user_id = ?', [$id]);
        flash('ok', 'Odhlášeno na všech zařízeních.');
        redirect('/admin/family.php');
    } elseif ($do === 'delete') {
        db_query('DELETE FROM family_users WHERE id = ?', [$id]);
        flash('ok', 'Účet smazán (jeho zprávy zůstaly).');
        redirect('/admin/family.php');
    }
    if ($errors) {
        flash('error', reset($errors));
        redirect('/admin/family.php');
    }
}

function family_app_url(): string
{
    return rtrim((string) config('BASE_URL'), '/') . '/rodina/';
}

$users = db_all('SELECT u.*, (SELECT COUNT(*) FROM family_sessions s WHERE s.user_id = u.id AND s.expires_at > NOW()) AS sessions FROM family_users u ORDER BY name');
$messages = db_all('SELECT * FROM messages ORDER BY created_at DESC LIMIT 15');
admin_header('Rodina', $admin);
?>
<h1>Rodina</h1>
<div class="card">
  Rodinná appka v mobilu: <a href="<?= e(family_app_url()) ?>"><?= e(family_app_url()) ?></a> – zprávy pro mámu (i hlasové),
  události do kalendáře a fotky do galerie. Na iPhonu v Safari: <strong>Sdílet → Přidat na plochu</strong>, na Androidu v Chrome:
  <strong>⋮ → Přidat na plochu</strong>. Každý člen rodiny má vlastní účet; jméno uvidí máma tak, jak je tu napsané („Jan ti posílá zprávu“, „Nová fotka · Jan“).
</div>

<div class="table-wrap"><table>
  <tr><th>Jméno</th><th>Přihlášení</th><th>Smí</th><th>Aktivní</th><th></th></tr>
  <?php foreach ($users as $u): $fid = 'fu' . (int) $u['id']; ?>
  <tr>
    <td><strong><?= e($u['name']) ?></strong><br><span class="muted"><?= e($u['username']) ?></span></td>
    <td class="muted"><?= $u['last_login_at'] ? 'naposledy ' . e(format_dt($u['last_login_at'])) : 'zatím ne' ?><br>přihlášen na <?= (int) $u['sessions'] ?> zař.</td>
    <td><?php foreach (FAMILY_PERMISSIONS as $k => $label): ?>
      <label class="check"><input form="<?= $fid ?>" type="checkbox" name="<?= $k ?>"<?= $u[$k] ? ' checked' : '' ?>> <?= e($label) ?></label>
    <?php endforeach; ?></td>
    <td><input form="<?= $fid ?>" type="checkbox" name="active"<?= $u['active'] ? ' checked' : '' ?>></td>
    <td class="actions">
      <form method="post" id="<?= $fid ?>"><?= csrf_field() ?><input type="hidden" name="do" value="perms"><input type="hidden" name="id" value="<?= (int) $u['id'] ?>"><button class="btn small" type="submit">Uložit</button></form>
      <form method="post"><?= csrf_field() ?><input type="hidden" name="do" value="password"><input type="hidden" name="id" value="<?= (int) $u['id'] ?>">
        <input type="password" name="password" placeholder="nové heslo" autocomplete="new-password" minlength="8" required style="width:9em">
        <button class="btn small secondary" type="submit">Změnit heslo</button></form>
      <form method="post"><?= csrf_field() ?><input type="hidden" name="do" value="logout"><input type="hidden" name="id" value="<?= (int) $u['id'] ?>"><button class="btn small secondary" type="submit">Odhlásit všude</button></form>
      <form method="post" data-confirm="Smazat účet „<?= e($u['name']) ?>“?"><?= csrf_field() ?><input type="hidden" name="do" value="delete"><input type="hidden" name="id" value="<?= (int) $u['id'] ?>"><button class="btn small danger" type="submit">Smazat</button></form>
    </td>
  </tr>
  <?php endforeach; ?>
  <?php if (!$users): ?><tr><td colspan="5" class="muted">Zatím žádné účty.</td></tr><?php endif; ?>
</table></div>

<form method="post" class="card">
  <h2>Nový účet</h2>
  <?= csrf_field() ?><input type="hidden" name="do" value="add">
  <label for="name">Jméno (uvidí ho máma, v 1. pádě)</label>
  <input type="text" id="name" name="name" maxlength="60" required placeholder="Jan">
  <label for="username">Přihlašovací jméno</label>
  <input type="text" id="username" name="username" maxlength="60" required placeholder="jan" autocapitalize="none" autocomplete="off">
  <label for="password">Heslo (aspoň 8 znaků)</label>
  <input type="password" id="password" name="password" minlength="8" required autocomplete="new-password">
  <label>Smí</label>
  <?php foreach (FAMILY_PERMISSIONS as $k => $label): ?>
    <label class="check"><input type="checkbox" name="<?= $k ?>"<?= $k === 'notify_tablet' ? '' : ' checked' ?>> <?= e($label) ?></label>
  <?php endforeach; ?>
  <div class="form-actions"><button class="btn" type="submit">Založit účet</button></div>
</form>

<h2>Poslední zprávy pro mámu</h2>
<div class="table-wrap"><table>
  <tr><th>Kdy</th><th>Od</th><th>Zpráva</th><th>Stav</th></tr>
  <?php foreach ($messages as $m): ?>
  <tr>
    <td><?= e(format_dt($m['created_at'])) ?></td>
    <td><?= e($m['sender_name']) ?></td>
    <td><?= $m['kind'] === 'voice' ? '🎤 hlasová' . ($m['duration_s'] ? ' (' . (int) $m['duration_s'] . ' s)' : '') : '' ?><?= $m['text'] ? ($m['kind'] === 'voice' ? '<br>' : '') . e($m['text']) : '' ?></td>
    <td><?= $m['heard_at'] ? '<span class="badge">slyšela ' . e(format_dt($m['heard_at'])) . '</span>' : ($m['shown_at'] ? '<span class="badge warn">ukázáno</span>' : '<span class="badge warn">čeká</span>') ?></td>
  </tr>
  <?php endforeach; ?>
  <?php if (!$messages): ?><tr><td colspan="4" class="muted">Zatím žádné zprávy.</td></tr><?php endif; ?>
</table></div>
<p class="muted">Hlasové zprávy se po <?= MESSAGES_KEEP_DAYS ?> dnech samy smažou.</p>
<?php admin_footer();
