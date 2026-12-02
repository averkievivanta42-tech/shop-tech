<?php

declare(strict_types=1);

namespace App\Controller;

use App\Http\Request;
use App\Http\Response;
use App\Repository\ProductRepository;

final class ProductController
{
    public function __construct(private readonly ProductRepository $products) {}

    public function index(Request $request): Response
    {
        $category = isset($request->query['category']) ? trim((string) $request->query['category']) : null;
        $brand = isset($request->query['brand']) ? trim((string) $request->query['brand']) : null;
        $search = isset($request->query['search']) ? trim((string) $request->query['search']) : null;

        $inStock = null;
        if (isset($request->query['inStock'])) {
            $raw = strtolower(trim((string) $request->query['inStock']));
            if ($raw === '1' || $raw === 'true') {
                $inStock = true;
            }
        }

        return Response::json($this->products->all($category, $brand, $inStock, $search));
    }

    public function show(Request $request): Response
    {
        $rawId = (string) ($request->params['id'] ?? '');
        if (!ctype_digit($rawId) || (int) $rawId <= 0) {
            return Response::json(['error' => 'Товар не знайдено'], 404);
        }

        $product = $this->products->find((int) $rawId);
        if ($product === null) {
            return Response::json(['error' => 'Товар не знайдено'], 404);
        }

        return Response::json($product);
    }

    public function related(Request $request): Response
    {
        $rawId = (string) ($request->params['id'] ?? '');
        if (!ctype_digit($rawId) || (int) $rawId <= 0) {
            return Response::json(['error' => 'Товар не знайдено'], 404);
        }

        $limit = isset($request->query['limit']) ? (int) $request->query['limit'] : 4;
        $limit = max(1, min(8, $limit));

        $related = $this->products->findRelated((int) $rawId, $limit);
        if ($related === null) {
            return Response::json(['error' => 'Товар не знайдено'], 404);
        }

        return Response::json($related);
    }
}
