<?php
declare(strict_types=1);

use App\Controllers\AdminController;
use App\Core\Response;
use App\Middleware\AdminGuard;

$router->add('GET', '/admin', static function (): never {
    if (empty($_SESSION['admin']['id'])) Response::redirect('/admin/login');
    AdminController::dashboard();
});
$router->add('GET', '/admin/login', static fn() => AdminController::loginForm());
$router->add('POST', '/admin/login', [AdminController::class, 'login']);
$router->add('POST', '/admin/logout', [AdminController::class, 'logout']);
$router->add('POST', '/admin/products', [AdminController::class, 'saveProduct']);
$router->add('POST', '/api/v1/admin/login', [AdminController::class, 'loginApi']);
$router->add('GET', '/api/v1/admin/me', static fn() => AdminController::me());
$router->add('GET', '/api/v1/admin/products', static fn($request) => AdminController::productsApi($request));
$router->add('POST', '/api/v1/admin/products', [AdminController::class, 'createProductApi']);
