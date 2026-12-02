<?php

declare(strict_types=1);

namespace App\Controller;

use App\Http\Request;
use App\Http\Response;
use App\Repository\ProductRepository;
use App\Repository\ReviewRepository;

final class ReviewController
{
    public function __construct(
        private readonly ReviewRepository $reviews,
        private readonly ProductRepository $products,
    ) {}

    public function store(Request $request): Response
    {
        if ($request->invalidJson) {
            return Response::json(['error' => 'Некоректний формат JSON'], 400);
        }

        $payload = $request->body ?? [];
        $productId = (int) ($payload['productId'] ?? 0);
        $author = trim((string) ($payload['author'] ?? ''));
        $rating = (int) ($payload['rating'] ?? 0);
        $text = trim((string) ($payload['text'] ?? ''));

        $errors = [];
        if ($productId <= 0) {
            $errors['productId'] = 'Вкажіть коректний товар';
        }
        if (mb_strlen($author, 'UTF-8') < 2) {
            $errors['author'] = "Вкажіть ім'я";
        }
        if ($rating < 1 || $rating > 5) {
            $errors['rating'] = 'Оцінка має бути від 1 до 5';
        }

        if (count($errors) > 0) {
            return Response::json(['errors' => $errors], 422);
        }

        if ($this->products->find($productId) === null) {
            return Response::json(['error' => 'Товар не знайдено'], 404);
        }

        $result = $this->reviews->create($productId, $author, $rating, $text);
        return Response::json($result, 201);
    }
}
