<?php

declare(strict_types=1);

/**
 * Скрипт наповнення бази даних SQLite (backend/database/catalog.sqlite)
 * початковими даними каталогу товарів та відгуків.
 *
 * Запуск: php backend/database/seed.php
 */

require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'database.php';

$jsonSourcePath = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR . 'products.json';

if (!file_exists($jsonSourcePath)) {
    fwrite(STDERR, "Помилка: не знайдено файл джерела даних: {$jsonSourcePath}\n");
    exit(1);
}

$rawJson = file_get_contents($jsonSourcePath);
$products = json_decode($rawJson ?: '[]', true);

if (!is_array($products) || count($products) === 0) {
    fwrite(STDERR, "Помилка: файл products.json порожній або містить некоректний JSON.\n");
    exit(1);
}

try {
    $pdo = getDbConnection();
    initializeDatabaseSchema($pdo);

    $pdo->beginTransaction();

    // Очищуємо таблиці товарів та відгуків перед повторним заповненням
    $pdo->exec('DELETE FROM reviews;');
    $pdo->exec('DELETE FROM products;');
    $pdo->exec("DELETE FROM sqlite_sequence WHERE name IN ('reviews');");

    $insertProduct = $pdo->prepare('
        INSERT INTO products (
            id, sku, brand, name, category, price, old_price,
            image, images_json, badge, in_stock, warranty,
            full_description, specs_json, rating, reviews_count,
            filter_attributes_json
        ) VALUES (
            :id, :sku, :brand, :name, :category, :price, :old_price,
            :image, :images_json, :badge, :in_stock, :warranty,
            :full_description, :specs_json, :rating, :reviews_count,
            :filter_attributes_json
        )
    ');

    $insertReview = $pdo->prepare('
        INSERT INTO reviews (product_id, author, rating, date, text)
        VALUES (:product_id, :author, :rating, :date, :text)
    ');

    $totalProducts = 0;
    $totalReviews = 0;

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
        $totalProducts++;

        if (!empty($item['reviews']) && is_array($item['reviews'])) {
            foreach ($item['reviews'] as $review) {
                $insertReview->execute([
                    ':product_id' => (int) $item['id'],
                    ':author' => (string) ($review['author'] ?? 'Покупець'),
                    ':rating' => (int) ($review['rating'] ?? 5),
                    ':date' => (string) ($review['date'] ?? date('d.m.Y')),
                    ':text' => (string) ($review['text'] ?? ''),
                ]);
                $totalReviews++;
            }
        }
    }

    $pdo->commit();

    echo "Базу даних SQLite успішно заповнено!\n";
    echo "Файл БД: " . getDatabasePath() . "\n";
    echo "Додано товарів: {$totalProducts}\n";
    echo "Додано відгуків: {$totalReviews}\n";
} catch (Throwable $e) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    fwrite(STDERR, "Помилка наповнення бази даних: " . $e->getMessage() . "\n");
    exit(1);
}
