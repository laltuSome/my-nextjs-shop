<?php
declare(strict_types=1);
header('X-Debug-Entry: rudranjali-index');
use App\Core\Request;
use App\Core\Response;
use App\Core\Router;

require dirname(__DIR__) . '/app/Core/bootstrap.php';

$scriptName = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
$baseDir = rtrim(dirname($scriptName), '/');
$requestUri = $_SERVER['REQUEST_URI'] ?? '/';
$parsedPath = parse_url($requestUri, PHP_URL_PATH) ?: '/';
$parsedQuery = parse_url($requestUri, PHP_URL_QUERY);

if ($baseDir !== '' && $baseDir !== '/' && str_starts_with($parsedPath, $baseDir)) {
    $parsedPath = substr($parsedPath, strlen($baseDir));
}
if ($scriptName !== '' && str_starts_with($parsedPath, $scriptName)) {
    $parsedPath = substr($parsedPath, strlen($scriptName));
}

$normalizedPath = '/' . ltrim($parsedPath, '/');
if ($normalizedPath === '//') {
    $normalizedPath = '/';
}

$_SERVER['REQUEST_URI'] = $normalizedPath . ($parsedQuery ? '?' . $parsedQuery : '');

$router = new Router();
require dirname(__DIR__) . '/routes/api.php';
require dirname(__DIR__) . '/routes/admin.php';

try {
    $router->dispatch(Request::capture());
} catch (Throwable $error) {
    $requestId = bin2hex(random_bytes(8));
    error_log(sprintf('[%s] %s', $requestId, $error->getMessage()));
    Response::json([
        'error' => 'internal_error',
        'message' => getenv('APP_DEBUG') === 'true' ? $error->getMessage() : 'An unexpected error occurred.',
        'requestId' => $requestId,
    ], 500);
}