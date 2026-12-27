<?php
declare(strict_types=1);

use App\Core\Database;

require dirname(__DIR__) . '/app/Core/bootstrap.php';
if (PHP_SAPI !== 'cli') {
    fwrite(STDERR, "This utility must run from the command line.\n");
    exit(1);
}
$db = Database::connection();
$db->exec('CREATE TABLE IF NOT EXISTS schema_migrations (migration VARCHAR(190) PRIMARY KEY, applied_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB');
$directory = dirname(__DIR__) . '/database/migrations';
$files = glob($directory . '/*.sql') ?: [];
sort($files, SORT_STRING);
foreach ($files as $file) {
    $name = basename($file);
    $check = $db->prepare('SELECT 1 FROM schema_migrations WHERE migration = ?');
    $check->execute([$name]);
    if ($check->fetchColumn()) {
        fwrite(STDOUT, "Skipped {$name}\n");
        continue;
    }
    try {
        $db->exec((string)file_get_contents($file));
        $insert = $db->prepare('INSERT INTO schema_migrations (migration) VALUES (?)');
        $insert->execute([$name]);
        fwrite(STDOUT, "Applied {$name}\n");
    } catch (Throwable $error) {
        fwrite(STDERR, "Failed {$name}: {$error->getMessage()}\n");
        exit(1);
    }
}
