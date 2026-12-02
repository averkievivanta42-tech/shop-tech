<?php

declare(strict_types=1);

/**
 * REST API каталогу товарів:
 *   GET /api/products.php                — отримати весь каталог товарів у JSON
 *   GET /api/products.php?id=1           — отримати один товар за ID
 *   GET /api/products.php?category=...   — фільтр за категорією
 *   GET /api/products.php?brand=...      — фільтр за брендом
 *   GET /api/products.php?inStock=1      — тільки товари в наявності
 *   GET /api/products.php?search=...     — пошук за назвою, брендом, артикулом або описом
 */

require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'database.php';

sendApiHeaders();

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'GET') {
    sendJsonResponse(['error' => 'Дозволено лише метод GET'], 405);
}

/**
 * Приводить число до int, якщо воно ціле, або до float.
 */
function formatNumber(mixed $value): int|float
{
    $floatVal = (float) $value;
    return floor($floatVal) === $floatVal ? (int) $floatVal : $floatVal;
}

/**
 * Перетворює рядок з таблиці products + його відгуки у формат JSON для фронтенду.
 */
function formatProductRow(array $row, array $reviews): array
{
    $images = json_decode($row['images_json'] ?? '[]', true);
    $specs = json_decode($row['specs_json'] ?? '{}', true);
    $filterAttributes = json_decode($row['filter_attributes_json'] ?? '{}', true);

    return [
        'id' => (int) $row['id'],
        'sku' => (string) $row['sku'],
        'brand' => (string) $row['brand'],
        'name' => (string) $row['name'],
        'category' => (string) $row['category'],
        'price' => formatNumber($row['price']),
        'oldPrice' => $row['old_price'] !== null ? formatNumber($row['old_price']) : null,
        'image' => (string) $row['image'],
        'images' => is_array($images) ? $images : [],
        'badge' => $row['badge'] !== null && $row['badge'] !== '' ? (string) $row['badge'] : null,
        'inStock' => (bool) ((int) $row['in_stock']),
        'warranty' => $row['warranty'] !== null ? (string) $row['warranty'] : '',
        'fullDescription' => $row['full_description'] !== null ? (string) $row['full_description'] : '',
        'specs' => is_array($specs) && count($specs) > 0 ? $specs : new stdClass(),
        'rating' => formatNumber($row['rating']),
        'reviewsCount' => (int) $row['reviews_count'],
        'reviews' => $reviews,
        'filterAttributes' => is_array($filterAttributes) && count($filterAttributes) > 0 ? $filterAttributes : new stdClass(),
    ];
}

try {
    $pdo = getDbConnection();
    initializeDatabaseSchema($pdo);

    // Якщо передано ?id=... — повертаємо конкретний товар
    if (isset($_GET['id']) && $_GET['id'] !== '') {
        $productId = (int) $_GET['id'];
        $stmt = $pdo->prepare('SELECT * FROM products WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $productId]);
        $row = $stmt->fetch();

        if (!$row) {
            sendJsonResponse(['error' => 'Товар не знайдено'], 404);
        }

        $revStmt = $pdo->prepare('
            SELECT id, author, rating, date, text
            FROM reviews
            WHERE product_id = :product_id
            ORDER BY id DESC
        ');
        $revStmt->execute([':product_id' => $productId]);
        $reviews = array_map(static function (array $rev): array {
            $item = [
                'id' => (int) $rev['id'],
                'author' => (string) $rev['author'],
                'rating' => (int) $rev['rating'],
                'date' => (string) $rev['date'],
            ];
            if (!empty($rev['text'])) {
                $item['text'] = (string) $rev['text'];
            }
            return $item;
        }, $revStmt->fetchAll());

        sendJsonResponse(formatProductRow($row, $reviews));
    }

    // Побудова SQL-фільтрів для списку товарів
    $conditions = [];
    $params = [];

    if (!empty($_GET['category']) && $_GET['category'] !== 'Усі') {
        $conditions[] = 'category = :category';
        $params[':category'] = trim((string) $_GET['category']);
    }

    if (!empty($_GET['brand'])) {
        $conditions[] = 'brand = :brand';
        $params[':brand'] = trim((string) $_GET['brand']);
    }

    if (isset($_GET['inStock']) && ($_GET['inStock'] === '1' || $_GET['inStock'] === 'true')) {
        $conditions[] = 'in_stock = 1';
    }

    $sql = 'SELECT * FROM products';
    if (count($conditions) > 0) {
        $sql .= ' WHERE ' . implode(' AND ', $conditions);
    }
    $sql .= ' ORDER BY id ASC';

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll();

    // Регістронезалежний пошук (з підтримкою кирилиці)
    if (!empty($_GET['search'])) {
        $query = trim((string) $_GET['search']);
        $rows = array_values(array_filter($rows, static function (array $row) use ($query): bool {
            $haystack = implode(' ', [
                $row['name'] ?? '',
                $row['brand'] ?? '',
                $row['sku'] ?? '',
                $row['category'] ?? '',
                $row['full_description'] ?? '',
            ]);
            return mb_stripos($haystack, $query, 0, 'UTF-8') !== false;
        }));
    }

    // Завантажуємо всі відгуки одним запитом та групуємо за product_id
    $reviewsByProduct = [];
    $revStmt = $pdo->query('SELECT id, product_id, author, rating, date, text FROM reviews ORDER BY id DESC');
    foreach ($revStmt->fetchAll() as $rev) {
        $pid = (int) $rev['product_id'];
        $formattedRev = [
            'id' => (int) $rev['id'],
            'author' => (string) $rev['author'],
            'rating' => (int) $rev['rating'],
            'date' => (string) $rev['date'],
        ];
        if (!empty($rev['text'])) {
            $formattedRev['text'] = (string) $rev['text'];
        }
        $reviewsByProduct[$pid][] = $formattedRev;
    }

    $result = array_map(
        static fn(array $row): array => formatProductRow($row, $reviewsByProduct[(int) $row['id']] ?? []),
        $rows
    );

    sendJsonResponse($result);
} catch (Throwable $e) {
    sendJsonResponse([
        'error' => 'Помилка сервера при отриманні каталогу',
        'details' => $e->getMessage(),
    ], 500);
}
