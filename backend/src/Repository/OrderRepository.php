<?php

declare(strict_types=1);

namespace App\Repository;

use PDO;
use Throwable;

final class OrderRepository
{
    public function __construct(private readonly PDO $pdo) {}

    public function all(): array
    {
        $orders = $this->pdo->query('SELECT * FROM orders ORDER BY id DESC')->fetchAll();
        $itemsStmt = $this->pdo->query('SELECT * FROM order_items ORDER BY id ASC');

        $itemsByOrder = [];
        foreach ($itemsStmt->fetchAll() as $item) {
            $oid = (int) $item['order_id'];
            $itemsByOrder[$oid][] = [
                'productId' => (int) $item['product_id'],
                'name' => (string) $item['product_name'],
                'price' => $this->formatNumber($item['unit_price']),
                'quantity' => (int) $item['quantity'],
                'lineTotal' => $this->formatNumber($item['line_total']),
            ];
        }

        return array_map(function (array $row) use ($itemsByOrder): array {
            $id = (int) $row['id'];
            return [
                'id' => $id,
                'orderNumber' => (string) $row['order_number'],
                'customer' => [
                    'fullName' => (string) $row['full_name'],
                    'phone' => (string) $row['phone'],
                    'email' => (string) $row['email'],
                    'city' => (string) $row['city'],
                    'deliveryMethod' => (string) $row['delivery_method'],
                    'deliveryAddress' => (string) $row['delivery_address'],
                    'paymentMethod' => (string) $row['payment_method'],
                    'comment' => (string) $row['comment'],
                ],
                'promoCode' => $row['promo_code'] !== null && $row['promo_code'] !== '' ? (string) $row['promo_code'] : null,
                'subtotal' => $this->formatNumber($row['subtotal']),
                'discount' => $this->formatNumber($row['discount']),
                'total' => $this->formatNumber($row['final_total']),
                'items' => $itemsByOrder[$id] ?? [],
                'createdAt' => (string) $row['created_at'],
            ];
        }, $orders);
    }

    public function create(array $orderData, array $lines): array
    {
        $this->pdo->beginTransaction();
        try {
            $stmt = $this->pdo->prepare(
                'INSERT INTO orders (
                    order_number, full_name, phone, email, city,
                    delivery_method, delivery_address, payment_method,
                    comment, promo_code, subtotal, discount, final_total
                ) VALUES (
                    :order_number, :full_name, :phone, :email, :city,
                    :delivery_method, :delivery_address, :payment_method,
                    :comment, :promo_code, :subtotal, :discount, :final_total
                )'
            );

            $stmt->execute([
                ':order_number' => $orderData['orderNumber'],
                ':full_name' => $orderData['fullName'],
                ':phone' => $orderData['phone'],
                ':email' => $orderData['email'],
                ':city' => $orderData['city'],
                ':delivery_method' => $orderData['deliveryMethod'],
                ':delivery_address' => $orderData['deliveryAddress'],
                ':payment_method' => $orderData['paymentMethod'],
                ':comment' => $orderData['comment'],
                ':promo_code' => $orderData['promoCode'],
                ':subtotal' => $orderData['subtotal'],
                ':discount' => $orderData['discount'],
                ':final_total' => $orderData['total'],
            ]);

            $orderId = (int) $this->pdo->lastInsertId();

            $lineStmt = $this->pdo->prepare(
                'INSERT INTO order_items (order_id, product_id, product_name, unit_price, quantity, line_total)
                 VALUES (:order_id, :product_id, :product_name, :unit_price, :quantity, :line_total)'
            );

            foreach ($lines as $line) {
                $lineStmt->execute([
                    ':order_id' => $orderId,
                    ':product_id' => $line['productId'],
                    ':product_name' => $line['name'],
                    ':unit_price' => $line['price'],
                    ':quantity' => $line['quantity'],
                    ':line_total' => $line['lineTotal'],
                ]);
            }

            $this->pdo->commit();

            return [
                'id' => $orderId,
                'orderNumber' => $orderData['orderNumber'],
                'subtotal' => $this->formatNumber($orderData['subtotal']),
                'discount' => $this->formatNumber($orderData['discount']),
                'total' => $this->formatNumber($orderData['total']),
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
        return (int) $this->pdo->query('SELECT COUNT(*) FROM orders')->fetchColumn();
    }

    private function formatNumber(mixed $value): int|float
    {
        $num = (float) $value;
        return floor($num) === $num ? (int) $num : $num;
    }
}
