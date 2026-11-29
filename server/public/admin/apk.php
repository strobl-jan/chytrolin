<?php
/** Admin: vydání Android aplikace (APK) a vynucení aktualizace. */
declare(strict_types=1);
require __DIR__ . '/../../src/bootstrap.php';
$admin = require_admin();

if (request_method() === 'POST') {
    csrf_verify();
    $do = (string) ($_POST['do'] ?? '');
    if ($do === 'upload') {
        $err = apk_store($_FILES['apk'] ?? [], (int) ($_POST['version_code'] ?? 0),
            trim((string) ($_POST['version_name'] ?? '')), trim((string) ($_POST['notes'] ?? '')));
        $err ? flash('error', $err) : flash('ok', 'APK nahráno. Tablety si ho stáhnou do 6 hodin, nebo hned po „Aktualizovat APK“.');
    } elseif ($do === 'push') {
        db_query("UPDATE devices SET pending_action = 'update_apk'");
        flash('ok', 'Tablety zkontrolují aktualizaci při dalším hlášení (do 5 minut).');
    } elseif ($do === 'delete') {
        apk_delete((int) ($_POST['version_code'] ?? 0));
        flash('ok', 'Vydání smazáno.');
    }
    redirect('/admin/apk.php');
}

$releases = db_all('SELECT * FROM apk_releases ORDER BY version_code DESC');
$latest = $releases[0] ?? null;
admin_header('Aplikace', $admin);
?>
<h1>Android aplikace</h1>
<p class="muted">Tablet si každých 6 hodin stáhne <code>/apk/latest.json</code>. Je-li <code>versionCode</code> vyšší než nainstalovaná,
stáhne APK, ověří SHA-256 a nainstaluje ho bez dotazu (aplikace je device owner).
APK musí být podepsané <strong>stejným klíčem</strong> jako nainstalovaná verze.</p>

<?php if ($latest): ?>
<div class="card">
  <strong>Aktuální vydání:</strong> <?= e($latest['version_name']) ?> (versionCode <?= (int) $latest['version_code'] ?>),
  <?= e(number_format($latest['size_bytes'] / 1048576, 1, ',', ' ')) ?> MB, nahráno <?= e(format_dt($latest['created_at'])) ?>
  <form method="post" class="form-actions">
    <?= csrf_field() ?><input type="hidden" name="do" value="push">
    <button class="btn" type="submit">Aktualizovat APK na tabletech teď</button>
  </form>
</div>
<?php endif; ?>

<h2>Nahrát novou verzi</h2>
<form method="post" enctype="multipart/form-data" class="card">
  <?= csrf_field() ?><input type="hidden" name="do" value="upload">
  <label for="apk">Soubor APK</label>
  <input type="file" id="apk" name="apk" accept=".apk,application/vnd.android.package-archive" required>
  <div class="hint">Build skript pojmenuje soubor <code>chytrolin-&lt;versionCode&gt;-&lt;versionName&gt;.apk</code>.</div>
  <div class="row">
    <div><label for="version_code">versionCode</label>
      <input type="number" id="version_code" name="version_code" min="1" value="<?= $latest ? (int) $latest['version_code'] + 1 : 1 ?>" required></div>
    <div><label for="version_name">versionName</label>
      <input type="text" id="version_name" name="version_name" maxlength="32" placeholder="1.0.1" required></div>
  </div>
  <label for="notes">Poznámka</label>
  <input type="text" id="notes" name="notes" maxlength="500">
  <div class="form-actions"><button class="btn" type="submit">Nahrát</button></div>
</form>

<?php if ($releases): ?>
<h2>Historie</h2>
<div class="table-wrap"><table>
  <tr><th>Verze</th><th>Nahráno</th><th>SHA-256</th><th>Poznámka</th><th></th></tr>
  <?php foreach ($releases as $r): ?>
  <tr>
    <td><?= e($r['version_name']) ?> <span class="muted">(<?= (int) $r['version_code'] ?>)</span></td>
    <td><?= e(format_dt($r['created_at'])) ?></td>
    <td class="muted"><code><?= e(substr($r['sha256'], 0, 16)) ?>…</code></td>
    <td><?= e($r['notes'] ?? '') ?></td>
    <td><form method="post" data-confirm="Smazat vydání <?= e($r['version_name']) ?>?"><?= csrf_field() ?>
      <input type="hidden" name="do" value="delete"><input type="hidden" name="version_code" value="<?= (int) $r['version_code'] ?>">
      <button class="btn small danger" type="submit">Smazat</button></form></td>
  </tr>
  <?php endforeach; ?>
</table></div>
<?php endif; ?>
<?php admin_footer();
