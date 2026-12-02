<?php

declare(strict_types=1);

namespace App\Http;

final class Response
{
    public function __construct(
        public readonly mixed $data,
        public readonly int $status = 200,
        public readonly array $headers = [],
    ) {}

    public static function json(mixed $data, int $status = 200, array $headers = []): self
    {
        return new self($data, $status, $headers);
    }

    public static function noContent(array $headers = []): self
    {
        return new self(null, 204, $headers);
    }

    public function send(array $allowedOrigins = [], ?string $requestOrigin = null): void
    {
        http_response_code($this->status);

        header('Cache-Control: no-store');
        header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
        header('Access-Control-Allow-Headers: Content-Type, Accept');
        header('Vary: Origin');

        if ($requestOrigin !== null && in_array($requestOrigin, $allowedOrigins, true)) {
            header('Access-Control-Allow-Origin: ' . $requestOrigin);
        } elseif ($requestOrigin === null && count($allowedOrigins) > 0) {
            header('Access-Control-Allow-Origin: ' . $allowedOrigins[0]);
        }

        foreach ($this->headers as $name => $value) {
            header($name . ': ' . $value);
        }

        if ($this->status === 204 || $this->data === null) {
            return;
        }

        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($this->data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}
