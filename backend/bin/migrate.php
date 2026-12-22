<?php
declare(strict_types=1);

use Store\Core\Database;

$root = dirname(__DIR__);
$envFile = dirname($root) . '/.env';
if (is_file($envFile)) foreach (file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
    $line=trim($line); if ($line==='' || str_starts_with($line,'#') || !str_contains($line,'=')) continue;
    [$key,$value]=explode('=',$line,2); $key=trim($key); $value=trim(trim($value),"\"'");
    if (preg_match('/^[A-Z][A-Z0-9_]*$/',$key) && getenv($key)===false) putenv("{$key}={$value}");
}
require_once $root . '/src/Core/Database.php';
$db=Database::connection();
$db->exec('CREATE TABLE IF NOT EXISTS schema_migrations (migration VARCHAR(190) PRIMARY KEY, applied_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4');
$files=glob($root.'/migrations/*.sql') ?: []; sort($files);
foreach ($files as $file) {
    $name=basename($file); $check=$db->prepare('SELECT 1 FROM schema_migrations WHERE migration=?'); $check->execute([$name]);
    if ($check->fetchColumn()) { fwrite(STDOUT,"skip {$name}\n"); continue; }
    $sql=file_get_contents($file); if ($sql===false) throw new RuntimeException("Cannot read {$name}");
    $db->beginTransaction();
    try {
        foreach (array_filter(array_map('trim',explode(';',$sql))) as $statement) $db->exec($statement);
        $insert=$db->prepare('INSERT INTO schema_migrations(migration) VALUES(?)'); $insert->execute([$name]); $db->commit();
        fwrite(STDOUT,"applied {$name}\n");
    } catch (Throwable $e) { if ($db->inTransaction()) $db->rollBack(); throw $e; }
}
