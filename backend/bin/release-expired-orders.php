<?php
declare(strict_types=1);

use Store\Core\Database;
use Store\Core\StockReservations;

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

$root = dirname(__DIR__);
$envFile = dirname($root) . '/.env';
if (is_file($envFile)) foreach (file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
    $line = trim($line);
    if ($line === '' || str_starts_with($line, '#') || !str_contains($line, '=')) continue;
    [$key, $value] = explode('=', $line, 2);
    $key = trim($key);
    $value = trim(trim($value), "\"'");
    if (preg_match('/^[A-Z][A-Z0-9_]*$/', $key) && getenv($key) === false) putenv("{$key}={$value}");
}
spl_autoload_register(static function (string $class) use ($root): void {
    $prefix = 'Store\\';
    if (!str_starts_with($class, $prefix)) return;
    $relative = str_replace('\\', '/', substr($class, strlen($prefix)));
    $file = $root . '/src/' . $relative . '.php';
    if (is_file($file)) require $file;
});

$expired = StockReservations::expire(Database::connection(), 500);
fwrite(STDOUT, "Expired orders processed: {$expired}\n");
