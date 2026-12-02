<?php

declare(strict_types=1);

/**
 * REST API замовлень:
 *   GET  /api/orders.php — отримати список оформлених замовлень з SQLite
 *   POST /api/orders.php — зберегти нове замовлення в SQLite
 */

require_once dirname(__DIR__) . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'database.php';

sendApiHeaders();

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

try {
    $pdo = getDbConnection();
    initializeDatabaseSchema($pdo);

    if ($method === 'GET') {
        $stmt = $pdo->query('SELECT * FROM orders ORDER BY id DESC');
        $orders = array_map(static function (array $row): array {
            return [
                'id' => (int) $row['id'],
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
                'items' => json_decode($row['items_json'] ?? '[]', true) ?: [],
                'finalTotal' => (float) $row['final_total'],
                'createdAt' => (string) $row['created_at'],
            ];
        }, $stmt->fetchAll());

        sendJsonResponse($orders);
    }

    if ($method === 'POST') {
        $rawBody = file_get_contents('php://input');
        $payload = json_decode($rawBody ?: '{}', true);

        if (!is_array($payload)) {
            sendJsonResponse(['error' => 'Некоректний JSON у тілі запиту'], 400);
        }

        $orderNumber = trim((string) ($payload['orderNumber'] ?? ('MT-' . random_int(10000, 99999))));
        $customer = is_array($payload['customer'] ?? null) ? $payload['customer'] : [];
        $items = is_array($payload['items'] ?? null) ? $payload['items'] : [];
        $finalTotal = (float) ($payload['finalTotal'] ?? 0);

        $fullName = trim((string) ($customer['fullName'] ?? ''));
        $phone = trim((string) ($customer['phone'] ?? ''));
        $email = trim((string) ($customer['email'] ?? ''));
        $city = trim((string) ($customer['city'] ?? ''));
        $deliveryMethod = trim((string) ($customer['deliveryMethod'] ?? 'nova-branch'));
        $deliveryAddress = trim((string) ($customer['deliveryAddress'] ?? ''));
        $paymentMethod = trim((string) ($customer['paymentMethod'] ?? 'cod'));
        $comment = trim((string) ($customer['comment'] ?? ''));

        if ($fullName === '' || $phone === '' || count($items) === 0) {
            sendJsonResponse(['error' => 'Недостатньо даних для збереження замовлення'], 422);
        }

        $stmt = $pdo->prepare('
            INSERT INTO orders (
                order_number, full_name, phone, email, city,
                delivery_method, delivery_address, payment_method,
                comment, items_json, final_total
            ) VALUES (
                :order_number, :full_name, :phone, :email, :city,
                :delivery_method, :delivery_address, :payment_method,
                :comment, :items_json, :final_total
            )
        ');

        $stmt->execute([
            ':order_number' => $orderNumber,
            ':full_name' => $fullName,
            ':phone' => $phone,
            ':email' => $email,
            ':city' => $city,
            ':delivery_method' => $deliveryMethod,
            ':delivery_address' => $deliveryAddress,
            ':payment_method' => $paymentMethod,
            ':comment' => $comment,
            ':items_json' => json_encode($items, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            ':final_total' => $finalTotal,
        ]);

        sendJsonResponse([
            'status' => 'ok',
            'id' => (int) $pdo->lastInsertId(),
            'orderNumber' => $orderNumber,
        ], 201);
    }

    sendJsonResponse(['error' => 'Метод не підтримується'], 405);
} catch (Throwable $e) {
    sendJsonResponse([
        'error' => 'Помилка сервера при роботі із замовленнями',
        'details' => $e->getMessage(),
    ], 500);
}
