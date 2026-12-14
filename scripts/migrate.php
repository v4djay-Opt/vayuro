<?php
declare(strict_types=1);
require_once dirname(__DIR__) . '/app/bootstrap.php';

$files = glob(dirname(__DIR__) . '/database/migrations/*.sql');
sort($files);
db()->exec('CREATE TABLE IF NOT EXISTS schema_migrations (migration VARCHAR(190) PRIMARY KEY, applied_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
$applied = db()->query('SELECT migration FROM schema_migrations')->fetchAll(PDO::FETCH_COLUMN);
foreach ($files as $file) {
    $name = basename($file);
    if (in_array($name, $applied, true)) continue;
    echo "Applying $name\n";
    $sql = file_get_contents($file);
    try {
        foreach (array_filter(array_map('trim', preg_split('/;\s*(?:\r?\n|$)/', $sql))) as $statement) {
            db()->exec($statement);
        }
        db()->prepare('INSERT INTO schema_migrations(migration) VALUES(?)')->execute([$name]);
    } catch (Throwable $e) {
        fwrite(STDERR, "Migration $name failed: {$e->getMessage()}\n");
        exit(1);
    }
}
echo "Migrations complete\n";
