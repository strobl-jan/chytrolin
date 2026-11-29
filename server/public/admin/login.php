<?php
declare(strict_types=1);
require __DIR__ . '/../../src/bootstrap.php';

if (current_admin()) {
    redirect('/admin/');
}
$error = null;
if (request_method() === 'POST') {
    csrf_verify();
    $error = admin_attempt_login(trim((string) ($_POST['username'] ?? '')), (string) ($_POST['password'] ?? ''));
    if ($error === null) {
        redirect('/admin/');
    }
}
admin_header('Přihlášení');
?>
<div class="card login">
  <h1>Přihlášení</h1>
  <?php if ($error): ?><div class="flash error"><?= e($error) ?></div><?php endif; ?>
  <form method="post">
    <?= csrf_field() ?>
    <label for="username">Uživatel</label>
    <input type="text" id="username" name="username" autocomplete="username" required autofocus>
    <label for="password">Heslo</label>
    <input type="password" id="password" name="password" autocomplete="current-password" required>
    <div class="form-actions"><button class="btn" type="submit">Přihlásit</button></div>
  </form>
</div>
<?php admin_footer();
