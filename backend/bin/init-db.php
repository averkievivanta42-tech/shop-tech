<?php

declare(strict_types=1);

require_once dirname(__DIR__) . '/bootstrap.php';

use App\Database;

$config = require dirname(__DIR__) . '/config.php';
$schemaPath = dirname(__DIR__) . '/db/schema.sql';
$seedJsonPath = dirname(__DIR__, 2) . '/public/products.json';

if (!is_file($schemaPath)) {
    fwrite(STDERR, "Не знайдено schema.sql\n");
    exit(1);
}

if (!is_file($seedJsonPath)) {
    fwrite(STDERR, "Не знайдено public/products.json\n");
    exit(1);
}

$products = json_decode((string) file_get_contents($seedJsonPath), true);
if (!is_array($products) || count($products) === 0) {
    fwrite(STDERR, "Порожній або некоректний products.json\n");
    exit(1);
}

$pdo = Database::connect($config['db']);
$pdo->exec((string) file_get_contents($schemaPath));

$pdo->beginTransaction();
try {
    $pdo->exec('DELETE FROM order_items');
    $pdo->exec('DELETE FROM orders');
    $pdo->exec('DELETE FROM reviews');
    $pdo->exec('DELETE FROM products');
    if ($pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'sqlite') {
        $pdo->exec("DELETE FROM sqlite_sequence WHERE name IN ('reviews', 'orders', 'order_items')");
    }

    $insertProduct = $pdo->prepare(
        'INSERT INTO products (
            id, sku, brand, name, category, price, old_price,
            image, images_json, badge, in_stock, warranty,
            full_description, specs_json, rating, reviews_count,
            filter_attributes_json
        ) VALUES (
            :id, :sku, :brand, :name, :category, :price, :old_price,
            :image, :images_json, :badge, :in_stock, :warranty,
            :full_description, :specs_json, :rating, :reviews_count,
            :filter_attributes_json
        )'
    );

    $insertReview = $pdo->prepare(
        'INSERT INTO reviews (product_id, author, rating, date, text)
         VALUES (:product_id, :author, :rating, :date, :text)'
    );

    $productCount = 0;
    $reviewCount = 0;

    foreach ($products as $item) {
        $insertProduct->execute([
            ':id' => (int) $item['id'],
            ':sku' => (string) $item['sku'],
            ':brand' => (string) $item['brand'],
            ':name' => (string) $item['name'],
            ':category' => (string) $item['category'],
            ':price' => (float) $item['price'],
            ':old_price' => isset($item['oldPrice']) && $item['oldPrice'] !== null ? (float) $item['oldPrice'] : null,
            ':image' => (string) $item['image'],
            ':images_json' => json_encode($item['images'] ?? [], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            ':badge' => isset($item['badge']) && $item['badge'] !== null ? (string) $item['badge'] : null,
            ':in_stock' => !empty($item['inStock']) ? 1 : 0,
            ':warranty' => isset($item['warranty']) ? (string) $item['warranty'] : null,
            ':full_description' => isset($item['fullDescription']) ? (string) $item['fullDescription'] : null,
            ':specs_json' => json_encode($item['specs'] ?? new stdClass(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            ':rating' => isset($item['rating']) ? (float) $item['rating'] : 5.0,
            ':reviews_count' => isset($item['reviewsCount']) ? (int) $item['reviewsCount'] : count($item['reviews'] ?? []),
            ':filter_attributes_json' => json_encode($item['filterAttributes'] ?? new stdClass(), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
        ]);
        $productCount++;

        foreach ($item['reviews'] ?? [] as $rev) {
            $insertReview->execute([
                ':product_id' => (int) $item['id'],
                ':author' => (string) ($rev['author'] ?? 'Покупець'),
                ':rating' => (int) ($rev['rating'] ?? 5),
                ':date' => (string) ($rev['date'] ?? date('d.m.Y')),
                ':text' => (string) ($rev['text'] ?? ''),
            ]);
            $reviewCount++;
        }
    }

    $pdo->commit();
    echo "База готова: {$config['db']['dsn']}, товарів: {$productCount}, відгуків: {$reviewCount}\n";
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    fwrite(STDERR, 'Помилка ініціалізації БД: ' . $e->getMessage() . "\n");
    exit(1);
}
