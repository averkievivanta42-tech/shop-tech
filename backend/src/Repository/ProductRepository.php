<?php

declare(strict_types=1);

namespace App\Repository;

use PDO;
use stdClass;

final class ProductRepository
{
    public function __construct(private readonly PDO $pdo) {}

    public function all(
        ?string $category = null,
        ?string $brand = null,
        ?bool $inStock = null,
        ?string $search = null
    ): array {
        $conditions = [];
        $params = [];

        if ($category !== null && $category !== '' && $category !== 'Усі') {
            $conditions[] = 'category = :category';
            $params[':category'] = $category;
        }

        if ($brand !== null && $brand !== '') {
            $conditions[] = 'brand = :brand';
            $params[':brand'] = $brand;
        }

        if ($inStock === true) {
            $conditions[] = 'in_stock = 1';
        }

        $sql = 'SELECT * FROM products';
        if (count($conditions) > 0) {
            $sql .= ' WHERE ' . implode(' AND ', $conditions);
        }
        $sql .= ' ORDER BY id ASC';

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll();

        if ($search !== null && $search !== '') {
            $rows = array_values(array_filter($rows, static function (array $row) use ($search): bool {
                $haystack = implode(' ', [
                    $row['name'] ?? '',
                    $row['brand'] ?? '',
                    $row['sku'] ?? '',
                    $row['category'] ?? '',
                    $row['full_description'] ?? '',
                ]);
                return mb_stripos($haystack, $search, 0, 'UTF-8') !== false;
            }));
        }

        $reviewsByProduct = $this->loadAllReviewsGrouped();

        return array_map(
            fn(array $row): array => $this->formatRow($row, $reviewsByProduct[(int) $row['id']] ?? []),
            $rows
        );
    }

    public function find(int $id): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM products WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $id]);
        $row = $stmt->fetch();

        if (!$row) {
            return null;
        }

        return $this->formatRow($row, $this->loadReviewsForProduct($id));
    }

    public function findRelated(int $id, int $limit = 4): ?array
    {
        $stmt = $this->pdo->prepare('SELECT category FROM products WHERE id = :id LIMIT 1');
        $stmt->execute([':id' => $id]);
        $target = $stmt->fetch();

        if (!$target) {
            return null;
        }

        $relStmt = $this->pdo->prepare(
            'SELECT * FROM products WHERE category = :category AND id != :id ORDER BY rating DESC, id ASC LIMIT :limit'
        );
        $relStmt->bindValue(':category', (string) $target['category'], PDO::PARAM_STR);
        $relStmt->bindValue(':id', $id, PDO::PARAM_INT);
        $relStmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $relStmt->execute();
        $rows = $relStmt->fetchAll();

        $reviewsByProduct = $this->loadAllReviewsGrouped();

        return array_map(
            fn(array $row): array => $this->formatRow($row, $reviewsByProduct[(int) $row['id']] ?? []),
            $rows
        );
    }

    public function count(): int
    {
        return (int) $this->pdo->query('SELECT COUNT(*) FROM products')->fetchColumn();
    }

    private function loadReviewsForProduct(int $productId): array
    {
        $stmt = $this->pdo->prepare(
            'SELECT id, author, rating, date, text FROM reviews WHERE product_id = :product_id ORDER BY id DESC'
        );
        $stmt->execute([':product_id' => $productId]);

        return array_map([$this, 'formatReview'], $stmt->fetchAll());
    }

    private function loadAllReviewsGrouped(): array
    {
        $stmt = $this->pdo->query('SELECT id, product_id, author, rating, date, text FROM reviews ORDER BY id DESC');
        $grouped = [];

        foreach ($stmt->fetchAll() as $rev) {
            $pid = (int) $rev['product_id'];
            $grouped[$pid][] = $this->formatReview($rev);
        }

        return $grouped;
    }

    private function formatReview(array $rev): array
    {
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
    }

    private function formatRow(array $row, array $reviews): array
    {
        $images = json_decode((string) ($row['images_json'] ?? '[]'), true);
        $specs = json_decode((string) ($row['specs_json'] ?? '{}'), true);
        $filterAttributes = json_decode((string) ($row['filter_attributes_json'] ?? '{}'), true);

        return [
            'id' => (int) $row['id'],
            'sku' => (string) $row['sku'],
            'brand' => (string) $row['brand'],
            'name' => (string) $row['name'],
            'category' => (string) $row['category'],
            'price' => $this->formatNumber($row['price']),
            'oldPrice' => $row['old_price'] !== null ? $this->formatNumber($row['old_price']) : null,
            'image' => (string) $row['image'],
            'images' => is_array($images) ? $images : [],
            'badge' => $row['badge'] !== null && $row['badge'] !== '' ? (string) $row['badge'] : null,
            'inStock' => (bool) ((int) $row['in_stock']),
            'warranty' => $row['warranty'] !== null ? (string) $row['warranty'] : '',
            'fullDescription' => $row['full_description'] !== null ? (string) $row['full_description'] : '',
            'specs' => is_array($specs) && count($specs) > 0 ? $specs : new stdClass(),
            'rating' => $this->formatNumber($row['rating']),
            'reviewsCount' => (int) $row['reviews_count'],
            'reviews' => $reviews,
            'filterAttributes' => is_array($filterAttributes) && count($filterAttributes) > 0 ? $filterAttributes : new stdClass(),
        ];
    }

    private function formatNumber(mixed $value): int|float
    {
        $num = (float) $value;
        return floor($num) === $num ? (int) $num : $num;
    }
}
