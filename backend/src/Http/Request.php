<?php

declare(strict_types=1);

namespace App\Http;

final class Request
{
    public function __construct(
        public readonly string $method,
        public readonly string $path,
        public readonly array $query,
        public readonly ?array $body,
        public readonly bool $invalidJson,
        public readonly ?string $origin,
        public readonly array $params = [],
    ) {}

    public static function fromGlobals(): self
    {
        $method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
        $uri = $_SERVER['REQUEST_URI'] ?? '/';
        $path = parse_url($uri, PHP_URL_PATH) ?: '/';
        $path = $path !== '/' ? rtrim($path, '/') : '/';

        $rawBody = file_get_contents('php://input');
        $body = null;
        $invalidJson = false;

        if ($rawBody !== false && trim($rawBody) !== '') {
            $decoded = json_decode($rawBody, true);
            if (json_last_error() !== JSON_ERROR_NONE || !is_array($decoded)) {
                $invalidJson = true;
            } else {
                $body = $decoded;
            }
        }

        $origin = isset($_SERVER['HTTP_ORIGIN']) ? rtrim((string) $_SERVER['HTTP_ORIGIN'], '/') : null;

        return new self(
            method: $method,
            path: $path,
            query: $_GET,
            body: $body,
            invalidJson: $invalidJson,
            origin: $origin,
        );
    }

    public function withParams(array $params): self
    {
        return new self(
            method: $this->method,
            path: $this->path,
            query: $this->query,
            body: $this->body,
            invalidJson: $this->invalidJson,
            origin: $this->origin,
            params: $params,
        );
    }
}
