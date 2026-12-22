<?php
declare(strict_types=1);

use Store\Core\Auth;
use Store\Core\Http;
use Store\Controllers\ApiController;

$root = dirname(__DIR__);
$envFile = dirname($root) . '/.env';
if (is_file($envFile)) {
    foreach (file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) ?: [] as $line) {
        $line = trim($line);
        if ($line === '' || str_starts_with($line, '#') || !str_contains($line, '=')) continue;
        [$key, $value] = explode('=', $line, 2);
        $key = trim($key);
        $value = trim(trim($value), "\"'");
        if (preg_match('/^[A-Z][A-Z0-9_]*$/', $key) && getenv($key) === false) putenv("{$key}={$value}");
    }
}

ini_set('display_errors', '0');
ini_set('log_errors', '1');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: strict-origin-when-cross-origin');
header('X-Frame-Options: DENY');
header('Permissions-Policy: camera=(), microphone=(), geolocation=()');

$allowedOrigin = getenv('FRONTEND_ORIGIN') ?: 'http://localhost:3000';
$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
if ($origin !== '' && hash_equals($allowedOrigin, $origin)) {
    header('Access-Control-Allow-Origin: ' . $origin);
    header('Access-Control-Allow-Credentials: true');
    header('Vary: Origin');
    header('Access-Control-Allow-Headers: Content-Type, X-CSRF-Token');
    header('Access-Control-Allow-Methods: GET, POST, PATCH, DELETE, OPTIONS');
}
if (($_SERVER['REQUEST_METHOD'] ?? '') === 'OPTIONS') { http_response_code(204); exit; }

set_exception_handler(static function (Throwable $error): void {
    error_log('[store-api] ' . $error::class . ': ' . $error->getMessage());
    Http::json(['error' => 'Internal server error'], 500);
});
spl_autoload_register(static function (string $class) use ($root): void {
    $prefix = 'Store\\';
    if (!str_starts_with($class, $prefix)) return;
    $relative = str_replace('\\', '/', substr($class, strlen($prefix)));
    $file = $root . '/src/' . $relative . '.php';
    if (is_file($file)) require $file;
});

Auth::start();

$uri = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$prefix = '/api/v1';
if (!str_starts_with($uri, $prefix)) Http::json(['error' => 'Not found'], 404);
$path = substr($uri, strlen($prefix));
(new ApiController())->dispatch($path);
