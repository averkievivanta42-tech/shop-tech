<?php

declare(strict_types=1);

namespace App\Http;

final class Router
{
    private array $routes = [];

    public function get(string $pattern, callable $handler): void
    {
        $this->add('GET', $pattern, $handler);
    }

    public function post(string $pattern, callable $handler): void
    {
        $this->add('POST', $pattern, $handler);
    }

    private function add(string $method, string $pattern, callable $handler): void
    {
        $normalized = $pattern !== '/' ? rtrim($pattern, '/') : '/';
        $regex = preg_replace('#\{([a-zA-Z_][a-zA-Z0-9_]*)\}#', '(?P<$1>[^/]+)', $normalized);
        $this->routes[] = [
            'method' => $method,
            'regex' => '#^' . $regex . '$#',
            'handler' => $handler,
        ];
    }

    public function dispatch(Request $request): Response
    {
        $allowedMethods = [];

        foreach ($this->routes as $route) {
            if (!preg_match($route['regex'], $request->path, $matches)) {
                continue;
            }

            $allowedMethods[] = $route['method'];

            if ($route['method'] !== $request->method) {
                continue;
            }

            $params = array_filter($matches, static fn($k) => is_string($k), ARRAY_FILTER_USE_KEY);
            $handler = $route['handler'];

            return $handler($request->withParams($params));
        }

        if ($request->method === 'OPTIONS') {
            $methods = array_values(array_unique(array_merge($allowedMethods, ['OPTIONS'])));
            return Response::noContent(['Allow' => implode(', ', $methods)]);
        }

        if (count($allowedMethods) > 0) {
            $methods = array_values(array_unique(array_merge($allowedMethods, ['OPTIONS'])));
            return Response::json(
                ['error' => 'Метод не дозволено'],
                405,
                ['Allow' => implode(', ', $methods)]
            );
        }

        return Response::json(['error' => 'Маршрут не знайдено'], 404);
    }
}
