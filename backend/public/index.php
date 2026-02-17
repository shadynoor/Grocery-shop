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
$router->post('/api/auth/user/register', [App\Controllers\UserAuthController::class, 'register']);
$router->post('/api/auth/user/login', [App\Controllers\UserAuthController::class, 'login']);
$router->post('/api/auth/user/register-and-login', [App\Controllers\UserAuthController::class, 'registerAndLogin']);
$router->get('/api/user/last-address', [App\Controllers\OrdersController::class, 'lastDeliveryAddress']);
$router->get('/api/products', [App\Controllers\ProductController::class, 'list']);
$router->get('/api/products/{id}', [App\Controllers\ProductController::class, 'get']);
$router->get('/api/categories', [App\Controllers\CategoryController::class, 'list']);
$router->post('/api/admin/categories', [App\Controllers\CategoryController::class, 'create']);
$router->delete('/api/admin/categories/{id}', [App\Controllers\CategoryController::class, 'delete']);
$router->get('/api/admin/products', [App\Controllers\ProductController::class, 'adminList']);
$router->post('/api/admin/products', [App\Controllers\ProductController::class, 'create']);
$router->put('/api/admin/products/{id}', [App\Controllers\ProductController::class, 'update']);
$router->delete('/api/admin/products/{id}', [App\Controllers\ProductController::class, 'delete']);
$router->post('/api/admin/products/{id}/images', [App\Controllers\ProductController::class, 'uploadImage']);
$router->get('/api/admin/orders', [App\Controllers\OrdersController::class, 'adminList']);
$router->post('/api/admin/orders/{id}/deliver', [App\Controllers\OrdersController::class, 'markDelivered']);
$router->get('/api/admin/users', [App\Controllers\UsersAdminController::class, 'list']);
$router->post('/api/admin/users', [App\Controllers\UsersAdminController::class, 'create']);
$router->put('/api/admin/users/{id}', [App\Controllers\UsersAdminController::class, 'update']);
$router->post('/api/admin/users/bulk', [App\Controllers\UsersAdminController::class, 'bulk']);
$router->post('/api/admin/users/{id}/reset-password', [App\Controllers\UsersAdminController::class, 'resetPassword']);
$router->post('/api/admin/users/{id}/avatar', [App\Controllers\UsersAdminController::class, 'uploadAvatar']);
$router->get('/api/admin/delivery-users', [App\Controllers\UsersAdminController::class, 'deliveryUsers']);
$router->get('/api/delivery/orders', [App\Controllers\OrdersController::class, 'deliveryList']);
$router->post('/api/delivery/orders/{id}/status', [App\Controllers\OrdersController::class, 'updateStatusByDelivery']);
$router->get('/api/admin/reports/summary', [App\Controllers\ReportsController::class, 'summary']);
$router->post('/api/paymob/initiate', [App\Controllers\PaymentController::class, 'initiate']);
$router->post('/api/paymob/webhook', [App\Controllers\PaymentController::class, 'webhook']);
$router->post('/api/orders/cod', [App\Controllers\OrdersController::class, 'createCod']);
$router->get('/api/orders/my', [App\Controllers\OrdersController::class, 'userList']);
$router->get('/api/orders/my/{id}/tracking', [App\Controllers\OrdersController::class, 'tracking']);
$router->post('/api/admin/orders/{id}/status', [App\Controllers\OrdersController::class, 'adminUpdateStatus']);
$router->post('/api/admin/orders/bulk-status', [App\Controllers\OrdersController::class, 'adminBulkUpdateStatus']);
$router->post('/api/admin/orders/{id}/assign-delivery', [App\Controllers\OrdersController::class, 'assignDelivery']);
$router->get('/api/settings/delivery', [App\Controllers\SettingsController::class, 'getDelivery']);
$router->get('/api/admin/settings/delivery', [App\Controllers\SettingsController::class, 'getDeliveryAdmin']);
$router->put('/api/admin/settings/delivery', [App\Controllers\SettingsController::class, 'updateDelivery']);


$router->dispatch();
