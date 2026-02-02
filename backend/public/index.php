<?php
declare(strict_types=1);
header("Access-Control-Allow-Origin: http://localhost:4200");
header("Access-Control-Allow-Headers: Content-Type, Access-Control-Allow-Headers, Authorization, X-Requested-With");
header("Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS");
header("Content-Type: application/json; charset=UTF-8");

require dirname(__DIR__).'/bootstrap.php';

use App\Config\Env;
use App\Http\Router;

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
  header('Access-Control-Allow-Origin: *');
  header('Access-Control-Allow-Headers: Content-Type, Authorization');
  header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
  http_response_code(204);
  exit;
}

header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Headers: Content-Type, Authorization');
header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');

$router = new Router();

$router->get('/api/health', fn() => ['status' => 'ok']);
$router->post('/api/auth/login', [App\Controllers\AuthController::class, 'login']);
$router->get('/api/products', [App\Controllers\ProductController::class, 'list']);
$router->get('/api/products/{id}', [App\Controllers\ProductController::class, 'get']);
$router->get('/api/categories', [App\Controllers\CategoryController::class, 'list']);
$router->post('/api/admin/categories', [App\Controllers\CategoryController::class, 'create']);
$router->get('/api/admin/products', [App\Controllers\ProductController::class, 'adminList']);
$router->post('/api/admin/products', [App\Controllers\ProductController::class, 'create']);
$router->put('/api/admin/products/{id}', [App\Controllers\ProductController::class, 'update']);
$router->delete('/api/admin/products/{id}', [App\Controllers\ProductController::class, 'delete']);
$router->post('/api/admin/products/{id}/images', [App\Controllers\ProductController::class, 'uploadImage']);
$router->get('/api/admin/orders', [App\Controllers\OrdersController::class, 'adminList']);
$router->post('/api/paymob/initiate', [App\Controllers\PaymentController::class, 'initiate']);
$router->post('/api/paymob/webhook', [App\Controllers\PaymentController::class, 'webhook']);
$router->post('/api/orders/cod', [App\Controllers\OrdersController::class, 'createCod']);

$router->dispatch();
