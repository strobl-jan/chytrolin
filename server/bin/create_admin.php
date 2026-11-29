<?php
/**
 * Vytvoří admin účet nebo změní heslo existujícímu.
 * Použití: php server/bin/create_admin.php jan
 * Heslo se zadá interaktivně (nezobrazuje se), nebo přes stdin: echo 'heslo' | php … jan
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit("Spouštějte z příkazové řádky.\n");
}
require __DIR__ . '/../src/bootstrap.php';

$username = trim((string) ($argv[1] ?? ''));
if (!preg_match('/^[a-zA-Z0-9._-]{2,64}$/', $username)) {
    fwrite(STDERR, "Použití: php server/bin/create_admin.php <uzivatel>\n");
    exit(1);
}

$interactive = function_exists('posix_isatty') && posix_isatty(STDIN);
if ($interactive) {
    echo 'Heslo: ';
    shell_exec('stty -echo');
}
$password = rtrim((string) fgets(STDIN), "\r\n");
if ($interactive) {
    shell_exec('stty echo');
    echo "\n";
}
if (mb_strlen($password) < 10) {
    fwrite(STDERR, "Heslo musí mít aspoň 10 znaků.\n");
    exit(1);
}

$hash = password_hash($password, PASSWORD_DEFAULT);
$existing = db_one('SELECT id FROM admin_users WHERE username = ?', [$username]);
if ($existing) {
    db_query('UPDATE admin_users SET password_hash = ? WHERE id = ?', [$hash, $existing['id']]);
    echo "Heslo uživatele $username změněno.\n";
} else {
    db_query('INSERT INTO admin_users (username, password_hash, created_at) VALUES (?, ?, ?)',
        [$username, $hash, db_datetime(now())]);
    echo "Uživatel $username vytvořen.\n";
}
