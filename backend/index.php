<?php

declare(strict_types=1);

require_once __DIR__ . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'database.php';

sendApiHeaders();

try {
    $pdo = getDbConnection();
    initializeDatabaseSchema($pdo);

    $productsCount = (int) $pdo->query('SELECT COUNT(*) FROM products')->fetchColumn();
    $reviewsCount = (int) $pdo->query('SELECT COUNT(*) FROM reviews')->fetchColumn();
    $ordersCount = (int) $pdo->query('SELECT COUNT(*) FROM orders')->fetchColumn();

    sendJsonResponse([
        'service' => 'МегаТренд PHP + SQLite Backend API',
        'status' => 'ok',
        'database' => [
            'driver' => 'SQLite (PDO)',
            'products' => $productsCount,
            'reviews' => $reviewsCount,
            'orders' => $ordersCount,
        ],
        'endpoints' => [
            'GET /api/products.php' => 'Список усіх товарів каталогу (підтримує ?id=, ?category=, ?brand=, ?inStock=1, ?search=)',
            'POST /api/reviews.php' => 'Додавання нового відгуку до товару',
            'GET /api/orders.php' => 'Перегляд збережених замовлень',
            'POST /api/orders.php' => 'Збереження нового замовлення',
        ],
    ]);
} catch (Throwable $e) {
    sendJsonResponse([
        'status' => 'error',
        'error' => $e->getMessage(),
    ], 500);
}
