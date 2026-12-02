<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/bootstrap.php';

use App\Controller\OrderController;
use App\Controller\ProductController;
use App\Controller\ReviewController;
use App\Database;
use App\Http\Request;
use App\Http\Response;
use App\Http\Router;
use App\Repository\OrderRepository;
use App\Repository\ProductRepository;
use App\Repository\ReviewRepository;

$config = require dirname(__DIR__) . '/config.php';
$request = Request::fromGlobals();

try {
    $pdo = Database::connect($config['db']);

    $productRepo = new ProductRepository($pdo);
    $orderRepo = new OrderRepository($pdo);
    $reviewRepo = new ReviewRepository($pdo);

    $productController = new ProductController($productRepo);
    $orderController = new OrderController($orderRepo, $productRepo);
    $reviewController = new ReviewController($reviewRepo, $productRepo);

    $router = new Router();

    $router->get('/', static fn(): Response => Response::json([
        'service' => 'MegaTrend Catalog API',
        'status' => 'ok',
        'counts' => [
            'products' => $productRepo->count(),
            'reviews' => $reviewRepo->count(),
            'orders' => $orderRepo->count(),
        ],
    ]));

    $router->get('/api/products', [$productController, 'index']);
    $router->get('/api/products/{id}', [$productController, 'show']);
    $router->get('/api/products/{id}/related', [$productController, 'related']);
    $router->get('/api/orders', [$orderController, 'index']);
    $router->post('/api/orders', [$orderController, 'store']);
    $router->post('/api/reviews', [$reviewController, 'store']);

    $response = $router->dispatch($request);
} catch (Throwable $e) {
    error_log((string) $e);
    $response = Response::json(['error' => 'Внутрішня помилка сервера'], 500);
}

$response->send($config['cors_origins'], $request->origin);
