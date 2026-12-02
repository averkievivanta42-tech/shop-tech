<?php

declare(strict_types=1);

namespace App\Controller;

use App\Http\Request;
use App\Http\Response;
use App\Repository\OrderRepository;
use App\Repository\ProductRepository;

final class OrderController
{
    public function __construct(
        private readonly OrderRepository $orders,
        private readonly ProductRepository $products,
    ) {}

    public function index(Request $request): Response
    {
        return Response::json($this->orders->all());
    }

    public function store(Request $request): Response
    {
        if ($request->invalidJson) {
            return Response::json(['error' => 'Некоректний формат JSON'], 400);
        }

        $payload = $request->body ?? [];
        $customerInput = is_array($payload['customer'] ?? null) ? $payload['customer'] : [];

        $fullName = trim((string) ($customerInput['fullName'] ?? (is_string($payload['customer'] ?? null) ? $payload['customer'] : '')));
        $phoneRaw = trim((string) ($customerInput['phone'] ?? ($payload['phone'] ?? '')));
        $email = trim((string) ($customerInput['email'] ?? ($payload['email'] ?? '')));
        $city = trim((string) ($customerInput['city'] ?? ($payload['city'] ?? '')));
        $deliveryMethod = trim((string) ($customerInput['deliveryMethod'] ?? ($payload['deliveryMethod'] ?? 'nova-branch')));
        $deliveryAddress = trim((string) ($customerInput['deliveryAddress'] ?? ($payload['deliveryAddress'] ?? '')));
        $paymentMethod = trim((string) ($customerInput['paymentMethod'] ?? ($payload['paymentMethod'] ?? 'cod')));
        $comment = trim((string) ($customerInput['comment'] ?? ($payload['comment'] ?? '')));
        $promoCode = strtoupper(trim((string) ($payload['promoCode'] ?? '')));
        $items = $payload['items'] ?? [];

        $errors = [];

        if (mb_strlen($fullName, 'UTF-8') < 2) {
            $errors['customer'] = "Вкажіть ім'я";
        }

        $cleanPhone = preg_replace('/[\s()-]+/', '', $phoneRaw) ?? '';
        if (!preg_match('/^\+?\d{10,13}$/', $cleanPhone)) {
            $errors['phone'] = 'Формат: +380ххххххххх';
        }

        if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $errors['email'] = 'Некоректний email';
        }

        if (!is_array($items) || count($items) === 0) {
            $errors['items'] = 'Кошик порожній';
        }

        if (count($errors) > 0) {
            return Response::json(['errors' => $errors], 422);
        }

        $lines = [];
        $subtotal = 0.0;

        foreach ($items as $item) {
            if (!is_array($item)) {
                return Response::json(['errors' => ['items' => 'Некоректна позиція в кошику']], 422);
            }

            $productId = (int) ($item['id'] ?? $item['productId'] ?? 0);
            $qty = (int) ($item['quantity'] ?? $item['qty'] ?? 0);

            if ($productId <= 0 || $qty <= 0) {
                return Response::json(['errors' => ['items' => 'Некоректний товар або кількість']], 422);
            }

            $product = $this->products->find($productId);
            if ($product === null) {
                return Response::json(['errors' => ['items' => "Товар №{$productId} не знайдено"]], 422);
            }

            $unitPrice = (float) $product['price'];
            $lineTotal = $unitPrice * $qty;
            $subtotal += $lineTotal;

            $lines[] = [
                'productId' => $productId,
                'name' => (string) $product['name'],
                'price' => $unitPrice,
                'quantity' => $qty,
                'lineTotal' => $lineTotal,
            ];
        }

        $discount = $this->calculateDiscount($promoCode, $subtotal);
        $appliedPromo = $discount > 0 ? $promoCode : null;
        $total = max(0.0, $subtotal - $discount);

        $orderNumber = 'MT-' . random_int(10000, 99999);

        $created = $this->orders->create([
            'orderNumber' => $orderNumber,
            'fullName' => $fullName,
            'phone' => $phoneRaw,
            'email' => $email,
            'city' => $city,
            'deliveryMethod' => $deliveryMethod !== '' ? $deliveryMethod : 'nova-branch',
            'deliveryAddress' => $deliveryAddress,
            'paymentMethod' => $paymentMethod !== '' ? $paymentMethod : 'cod',
            'comment' => $comment,
            'promoCode' => $appliedPromo,
            'subtotal' => $subtotal,
            'discount' => $discount,
            'total' => $total,
        ], $lines);

        return Response::json($created, 201);
    }

    private function calculateDiscount(string $promoCode, float $subtotal): float
    {
        if ($promoCode === '' || $subtotal <= 0) {
            return 0.0;
        }

        return match ($promoCode) {
            '2027' => round($subtotal * 0.25),
            'STUDENT10', 'KPI10' => round($subtotal * 0.10),
            'VUE20' => round($subtotal * 0.20),
            'PROMO500' => min(500.0, $subtotal),
            default => 0.0,
        };
    }
}
