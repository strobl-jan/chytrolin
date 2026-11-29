<?php
/**
 * Aplikuje nové migrace ze server/sql/migrations (NNN_nazev.sql).
 * Použití: php server/bin/migrate.php
 */
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit("Spouštějte z příkazové řádky.\n");
}
require __DIR__ . '/../src/bootstrap.php';

db()->exec(
    'CREATE TABLE IF NOT EXISTS schema_version (
        version     INT UNSIGNED NOT NULL PRIMARY KEY,
        name        VARCHAR(190) NOT NULL,
        applied_at  DATETIME     NOT NULL
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_czech_ci'
);

$applied = array_map('intval', array_column(db_all('SELECT version FROM schema_version'), 'version'));
$files = glob(APP_ROOT . '/sql/migrations/[0-9][0-9][0-9]_*.sql') ?: [];
sort($files);

$count = 0;
foreach ($files as $file) {
    $version = (int) substr(basename($file), 0, 3);
    if (in_array($version, $applied, true)) {
        continue;
    }
    echo 'Migrace ' . basename($file) . ' … ';
    $sql = (string) file_get_contents($file);
    // Odstranit řádkové komentáře a rozdělit na příkazy (středník na konci řádku)
    $sql = preg_replace('/^\s*--.*$/m', '', $sql) ?? '';
    $statements = array_filter(array_map('trim', preg_split('/;\s*$/m', $sql) ?: []));
    try {
        foreach ($statements as $stmt) {
            db()->exec($stmt);
        }
    } catch (Throwable $e) {
        echo "CHYBA\n" . $e->getMessage() . "\n";
        echo "Pozor: DDL příkazy v MariaDB nejdou vrátit – zkontrolujte stav databáze ručně.\n";
        exit(1);
    }
    db_query('INSERT INTO schema_version (version, name, applied_at) VALUES (?, ?, ?)',
        [$version, basename($file), db_datetime(now())]);
    echo "OK\n";
    $count++;
}
echo $count ? "Hotovo, aplikováno migrací: $count\n" : "Databáze je aktuální.\n";
