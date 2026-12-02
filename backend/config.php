<?php

declare(strict_types=1);

$envOrigin = getenv('CORS_ORIGIN');
$allowedOrigins = [
    'http://localhost:5173',
    'http://127.0.0.1:5173',
    'http://localhost:4173',
    'http://127.0.0.1:4173',
];

if ($envOrigin !== false && $envOrigin !== '') {
    $allowedOrigins[] = rtrim($envOrigin, '/');
}

return [
    'db' => [
        'dsn' => getenv('DB_DSN') ?: 'sqlite:' . __DIR__ . '/var/catalog.sqlite',
        'user' => getenv('DB_USER') ?: null,
        'pass' => getenv('DB_PASS') ?: null,
    ],
    'cors_origins' => array_values(array_unique($allowedOrigins)),
];
