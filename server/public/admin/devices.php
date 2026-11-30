<?php
/** Admin: zařízení (tablety) – párování, obnovení, smazání. */
declare(strict_types=1);
require __DIR__ . '/../../src/bootstrap.php';
$admin = require_admin();

$newToken = null;
if (request_method() === 'POST') {
    csrf_verify();
    $do = (string) ($_POST['do'] ?? '');
    $deviceId = (int) ($_POST['id'] ?? 0);
    if ($do === 'add') {
        $name = trim((string) ($_POST['name'] ?? '')) ?: 'Tablet';
        $token = device_generate_token();
        db_query('INSERT INTO devices (name, token_hash, created_at) VALUES (?, ?, ?)',
            [mb_substr($name, 0, 100), device_token_hash($token), db_datetime(now())]);
        // Token ukážeme jen jednou – v DB je pouze jeho hash
        $_SESSION['new_device_token'] = $token;
        $_SESSION['new_pair_code'] = device_new_pair_code((int) db()->lastInsertId());
        redirect('/admin/devices.php?new=1');
    } elseif ($do === 'pair_code') {
        $_SESSION['new_pair_code'] = device_new_pair_code($deviceId);
        $_SESSION['new_pair_device'] = $deviceId;
        redirect('/admin/devices.php?new=1');
    } elseif ($do === 'reload') {
        db_query("UPDATE devices SET pending_action = 'reload' WHERE id = ?", [$deviceId]);
        flash('ok', 'Tablet se obnoví při další kontrole (do 5 minut).');
    } elseif ($do === 'update_apk') {
        db_query("UPDATE devices SET pending_action = 'update_apk' WHERE id = ?", [$deviceId]);
        flash('ok', 'Tablet zkontroluje aktualizaci APK do 5 minut.');
    } elseif ($do === 'reload_all') {
        db_query("UPDATE devices SET pending_action = 'reload'");
        flash('ok', 'Všechna zařízení se obnoví do 5 minut.');
    } elseif ($do === 'delete') {
        db_query('DELETE FROM devices WHERE id = ?', [$deviceId]);
        flash('ok', 'Zařízení smazáno – jeho odkaz už nefunguje.');
    }
    redirect('/admin/devices.php');
}

$newCode = null;
if (isset($_GET['new'])) {
    $newToken = $_SESSION['new_device_token'] ?? null;
    $newCode = $_SESSION['new_pair_code'] ?? null;
    unset($_SESSION['new_device_token'], $_SESSION['new_pair_code'], $_SESSION['new_pair_device']);
}

$devices = db_all('SELECT * FROM devices ORDER BY name');
admin_header('Zařízení', $admin);
?>
<h1>Zařízení</h1>

<?php if ($newCode): ?>
<div class="card">
  <strong>Párovací kód</strong> (platí 30 minut, jen jednou):
  <p class="pair-code"><?= e(substr($newCode, 0, 3) . ' ' . substr($newCode, 3)) ?></p>
  <p class="hint">Otevřete Chytrolín na tabletu – ukáže obrazovku „Spárování tabletu“ – a zadejte tento kód.</p>
</div>
<?php endif; ?>
<?php if ($newToken): $url = rtrim((string) config('BASE_URL'), '/') . '/?pair=' . $newToken; ?>
<div class="card">
  <strong>Alternativa – odkaz</strong> (pro prohlížeč v počítači; zobrazuje se jen teď):
  <p class="token"><?= e($url) ?></p>
  <p class="hint">Do Android aplikace se token předá při instalaci (viz docs/TABLET_SETUP.md):<br>
  <code>adb shell am start -n cz.vaswebar.chytrolin/.MainActivity --es pair <?= e($newToken) ?></code></p>
</div>
<?php endif; ?>

<?php if ($devices): ?>
<div class="table-wrap"><table>
  <tr><th>Název</th><th>Naposledy online</th><th>IP</th><th>Baterie</th><th>Web / APK</th><th></th></tr>
  <?php foreach ($devices as $d): ?>
  <tr>
    <td><?= e($d['name']) ?><br><span class="muted">přidáno <?= e(format_dt($d['created_at'])) ?></span></td>
    <td><?= e(ago($d['last_seen_at'])) ?></td>
    <td class="muted"><?= e($d['last_ip'] ?? '—') ?></td>
    <td><?= $d['battery_pct'] === null ? '—' : e($d['battery_pct']) . ' %' . ($d['is_charging'] ? ' ⚡' : '') ?></td>
    <td><?= e($d['web_version'] ?? '—') ?> / <?= e($d['apk_version'] ?? '—') ?><?= $d['apk_version_code'] ? ' (' . (int) $d['apk_version_code'] . ')' : '' ?><?= $d['pending_action'] ? '<br><span class="badge warn">čeká: ' . e($d['pending_action']) . '</span>' : '' ?></td>
    <td class="actions">
      <form method="post"><?= csrf_field() ?><input type="hidden" name="do" value="reload"><input type="hidden" name="id" value="<?= (int) $d['id'] ?>">
        <button class="btn small" type="submit">Obnovit tablet</button></form>
      <form method="post"><?= csrf_field() ?><input type="hidden" name="do" value="update_apk"><input type="hidden" name="id" value="<?= (int) $d['id'] ?>">
        <button class="btn small secondary" type="submit">Aktualizovat APK</button></form>
      <form method="post"><?= csrf_field() ?><input type="hidden" name="do" value="pair_code"><input type="hidden" name="id" value="<?= (int) $d['id'] ?>">
        <button class="btn small secondary" type="submit" title="Spárovat znovu (např. po přeinstalaci)">Párovací kód</button></form>
      <form method="post" data-confirm="Smazat zařízení „<?= e($d['name']) ?>“? Tablet bude potřeba spárovat znovu.">
        <?= csrf_field() ?><input type="hidden" name="do" value="delete"><input type="hidden" name="id" value="<?= (int) $d['id'] ?>">
        <button class="btn small danger" type="submit">Smazat</button></form>
    </td>
  </tr>
  <?php endforeach; ?>
</table></div>
<p class="actions">
  <form method="post"><?= csrf_field() ?><input type="hidden" name="do" value="reload_all"><button class="btn secondary" type="submit">Obnovit všechna zařízení</button></form>
  <span class="muted">Aktuální verze webu: <?= e(app_version()) ?> · <a href="/admin/apk.php">Vydání aplikace</a></span>
</p>
<?php else: ?>
<p class="muted">Zatím žádné zařízení.</p>
<?php endif; ?>

<h2>Přidat zařízení</h2>
<form method="post" class="card actions">
  <?= csrf_field() ?><input type="hidden" name="do" value="add">
  <input type="text" name="name" placeholder="Název, např. Tablet máma" maxlength="100" required>
  <button class="btn" type="submit">Přidat a vytvořit odkaz</button>
</form>
<?php admin_footer();
