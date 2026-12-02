<?php

declare(strict_types=1);

namespace App\Repository;

use PDO;
use Throwable;

final class ReviewRepository
{
    public function __construct(private readonly PDO $pdo) {}

    public function create(int $productId, string $author, int $rating, string $text): array
    {
        $dateStr = date('d.m.Y');

        $this->pdo->beginTransaction();
        try {
            $insertStmt = $this->pdo->prepare(
                'INSERT INTO reviews (product_id, author, rating, date, text)
                 VALUES (:product_id, :author, :rating, :date, :text)'
            );
            $insertStmt->execute([
                ':product_id' => $productId,
                ':author' => $author,
                ':rating' => $rating,
                ':date' => $dateStr,
                ':text' => $text,
            ]);

            $reviewId = (int) $this->pdo->lastInsertId();

            $statsStmt = $this->pdo->prepare(
                'SELECT COUNT(*) AS cnt, AVG(rating) AS avg_rating FROM reviews WHERE product_id = :product_id'
            );
            $statsStmt->execute([':product_id' => $productId]);
            $stats = $statsStmt->fetch();

            $newCount = (int) ($stats['cnt'] ?? 0);
            $newRating = round((float) ($stats['avg_rating'] ?? 5.0), 1);

            $updateStmt = $this->pdo->prepare(
                'UPDATE products SET rating = :rating, reviews_count = :reviews_count WHERE id = :id'
            );
            $updateStmt->execute([
                ':rating' => $newRating,
                ':reviews_count' => $newCount,
                ':id' => $productId,
            ]);

            $this->pdo->commit();

            return [
                'review' => [
                    'id' => $reviewId,
                    'author' => $author,
                    'rating' => $rating,
                    'date' => $dateStr,
                    'text' => $text,
                ],
                'rating' => $newRating,
                'reviewsCount' => $newCount,
            ];
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $e;
        }
    }

    public function count(): int
    {
        return (int) $this->pdo->query('SELECT COUNT(*) FROM reviews')->fetchColumn();
    }
}
