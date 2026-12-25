<?php
declare(strict_types=1);

use App\Core\Database;
use App\Core\Request;
use App\Core\Response;
use App\Core\Router;

require dirname(__DIR__) . '/app/Core/bootstrap.php';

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
