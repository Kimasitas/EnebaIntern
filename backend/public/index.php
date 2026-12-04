<?php

declare(strict_types=1);

use App\Controllers\AuthController;
use App\Controllers\CheckoutController;
use App\Controllers\FiltersController;
use App\Controllers\HomeController;
use App\Controllers\OrderController;
use App\Controllers\ProductController;
use App\Controllers\SearchController;
use App\Database;
use App\Middleware\CorsMiddleware;
use App\Middleware\JwtMiddleware;
use Dotenv\Dotenv;
use Slim\Factory\AppFactory;

require __DIR__ . '/../vendor/autoload.php';

// Load .env locally; in production (Render) real env vars are used instead.
if (file_exists(__DIR__ . '/../.env')) {
    Dotenv::createImmutable(__DIR__ . '/..')->safeLoad();
}

$app = AppFactory::create();

$app->addBodyParsingMiddleware();   // parses JSON request bodies into $request->getParsedBody()
$app->addRoutingMiddleware();
$app->add(new CorsMiddleware());    // added after routing so it also wraps error responses
$app->addErrorMiddleware(
    ($_ENV['APP_ENV'] ?? 'production') !== 'production',
    true,
    true
);

// --- Routes -----------------------------------------------------------------

$app->get('/api/health', function ($request, $response) {
    $dbOk = false;
    try {
        Database::pdo()->query('SELECT 1');
        $dbOk = true;
    } catch (\Throwable $e) {
        // leave $dbOk = false; the health endpoint must never throw
    }

    $response->getBody()->write(json_encode(['status' => 'ok', 'db' => $dbOk]));
    return $response->withHeader('Content-Type', 'application/json');
});

// CORS preflight for any route
$app->options('/{routes:.+}', fn ($request, $response) => $response);

$app->get('/api/products', [ProductController::class, 'list']);
$app->get('/api/products/{slug}', [ProductController::class, 'show']);
$app->get('/api/filters', [FiltersController::class, 'index']);
$app->get('/api/search', [SearchController::class, 'search']);

$app->post('/api/auth/register', [AuthController::class, 'register']);
$app->post('/api/auth/login', [AuthController::class, 'login']);
$app->get('/api/auth/me', [AuthController::class, 'me'])->add(new JwtMiddleware());

// Signed-in only
$app->post('/api/checkout', [CheckoutController::class, 'checkout'])->add(new JwtMiddleware());
$app->get('/api/orders', [OrderController::class, 'list'])->add(new JwtMiddleware());
$app->get('/api/orders/{id}', [OrderController::class, 'show'])->add(new JwtMiddleware());

// Homepage: one layout endpoint + one content endpoint per block
$app->get('/api/home', [HomeController::class, 'layout']);
$app->get('/api/home/banners', [HomeController::class, 'banners']);
$app->get('/api/home/best-sellers', [HomeController::class, 'bestSellers']);
$app->get('/api/home/deals', [HomeController::class, 'deals']);
$app->get('/api/home/new-releases', [HomeController::class, 'newReleases']);

$app->run();
