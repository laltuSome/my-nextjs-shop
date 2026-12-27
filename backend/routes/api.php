<?php
declare(strict_types=1);

use App\Controllers\BookingController;
use App\Controllers\ProductBookingController;
use App\Controllers\StoreController;
use App\Core\Response;

$router->add('GET', '/api/v1/health', static fn() => Response::json(['status' => 'ok', 'version' => '1.0']));
$router->add('GET', '/api/v1/homepage', [StoreController::class, 'homepage']);
$router->add('GET', '/api/v1/products', [StoreController::class, 'products']);
$router->add('GET', '/api/v1/products/{slug}/variants', [StoreController::class, 'variants']);
$router->add('GET', '/api/v1/products/{slug}', [StoreController::class, 'product']);
$router->add('GET', '/api/v1/puja-presets', [StoreController::class, 'pujaPresets']);
$router->add('GET', '/api/v1/categories', [StoreController::class, 'categories']);
$router->add('GET', '/api/v1/categories/{slug}', [StoreController::class, 'category']);
$router->add('GET', '/api/v1/puja-items', [StoreController::class, 'pujaItems']);
$router->add('GET', '/api/v1/pages/{slug}', [StoreController::class, 'page']);
$router->add('GET', '/api/v1/posts', [StoreController::class, 'posts']);
$router->add('GET', '/api/v1/posts/{slug}', [StoreController::class, 'post']);
$router->add('GET', '/api/v1/post-categories', [StoreController::class, 'postCategories']);
$router->add('GET', '/api/v1/menus', [StoreController::class, 'menus']);
$router->add('GET', '/api/v1/settings/public', [StoreController::class, 'publicSettings']);
$router->add('GET', '/api/v1/footer', [StoreController::class, 'footer']);
$router->add('GET', '/api/v1/product-payments/settings', [ProductBookingController::class, 'settings']);
$router->add('POST', '/api/v1/product-bookings', [ProductBookingController::class, 'create']);
$router->add('POST', '/api/v1/product-bookings/{id}/payment', [ProductBookingController::class, 'submitPayment']);
$router->add('POST', '/api/v1/bookings', [BookingController::class, 'create']);
