<?php

declare(strict_types=1);

/**
 * REST API відгуків:
 *   POST /api/reviews.php — додати відгук до товару в SQLite та перерахувати його рейтинг
 */

require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'database.php';

sendApiHeaders();

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
    sendJsonResponse(['error' => 'Дозволено лише метод POST'], 405);
}

$rawBody = file_get_contents('php://input');
$payload = json_decode($rawBody ?: '{}', true);

if (!is_array($payload)) {
    sendJsonResponse(['error' => 'Некоректний JSON у тілі запиту'], 400);
}

$productId = isset($payload['productId']) ? (int) $payload['productId'] : 0;
$author = trim((string) ($payload['author'] ?? ''));
$rating = isset($payload['rating']) ? (int) $payload['rating'] : 0;
$text = trim((string) ($payload['text'] ?? ''));

if ($productId <= 0 || $author === '' || $rating < 1 || $rating > 5) {
    sendJsonResponse(['error' => 'Заповніть коректно productId, author та rating (1-5)'], 422);
}

try {
    $pdo = getDbConnection();
    initializeDatabaseSchema($pdo);

    $checkStmt = $pdo->prepare('SELECT id FROM products WHERE id = :id LIMIT 1');
    $checkStmt->execute([':id' => $productId]);
    if (!$checkStmt->fetch()) {
        sendJsonResponse(['error' => 'Товар не знайдено'], 404);
    }

    $dateStr = date('d.m.Y');

    $pdo->beginTransaction();

    $insertStmt = $pdo->prepare('
        INSERT INTO reviews (product_id, author, rating, date, text)
        VALUES (:product_id, :author, :rating, :date, :text)
    ');
    $insertStmt->execute([
        ':product_id' => $productId,
        ':author' => $author,
        ':rating' => $rating,
        ':date' => $dateStr,
        ':text' => $text,
    ]);

    $newReviewId = (int) $pdo->lastInsertId();

    // Перераховуємо середній рейтинг та кількість відгуків товару
    $statsStmt = $pdo->prepare('
        SELECT COUNT(*) AS cnt, AVG(rating) AS avg_rating
        FROM reviews
        WHERE product_id = :product_id
    ');
    $statsStmt->execute([':product_id' => $productId]);
    $stats = $statsStmt->fetch();

    $newCount = (int) ($stats['cnt'] ?? 0);
    $newRating = round((float) ($stats['avg_rating'] ?? 5.0), 1);

    $updateProduct = $pdo->prepare('
        UPDATE products
        SET rating = :rating, reviews_count = :reviews_count
        WHERE id = :id
    ');
    $updateProduct->execute([
        ':rating' => $newRating,
        ':reviews_count' => $newCount,
        ':id' => $productId,
    ]);

    $pdo->commit();

    $reviewResponse = [
        'id' => $newReviewId,
        'author' => $author,
        'rating' => $rating,
        'date' => $dateStr,
        'text' => $text,
    ];

    sendJsonResponse([
        'review' => $reviewResponse,
        'rating' => $newRating,
        'reviewsCount' => $newCount,
    ], 201);
} catch (Throwable $e) {
    if (isset($pdo) && $pdo->inTransaction()) {
        $pdo->rollBack();
    }
    sendJsonResponse([
        'error' => 'Не вдалося зберегти відгук',
        'details' => $e->getMessage(),
    ], 500);
}
