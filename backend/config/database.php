<?php

declare(strict_types=1);

/**
 * Повертає шлях до файлу бази даних SQLite.
 */
function getDatabasePath(): string
{
    return dirname(__DIR__) . DIRECTORY_SEPARATOR . 'database' . DIRECTORY_SEPARATOR . 'catalog.sqlite';
}

/**
 * Створює та повертає підключення PDO до бази даних SQLite.
 */
function getDbConnection(): PDO
{
    $dbPath = getDatabasePath();
    $dbDir = dirname($dbPath);

    if (!is_dir($dbDir)) {
        mkdir($dbDir, 0775, true);
    }

    $pdo = new PDO('sqlite:' . $dbPath);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    $pdo->exec('PRAGMA foreign_keys = ON;');

    return $pdo;
}

/**
 * Застосовує SQL-схему, якщо таблиці ще не створені.
 */
function initializeDatabaseSchema(PDO $pdo): void
{
    $schemaPath = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'database' . DIRECTORY_SEPARATOR . 'schema.sql';
    $sql = file_get_contents($schemaPath);
    if ($sql === false) {
        throw new RuntimeException('Не вдалося прочитати файл schema.sql');
    }
    $pdo->exec($sql);
}

/**
 * Встановлює CORS та JSON-заголовки для API-відповідей.
 */
function sendApiHeaders(): void
{
    header('Content-Type: application/json; charset=utf-8');
    header('Access-Control-Allow-Origin: *');
    header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
    header('Access-Control-Allow-Headers: Content-Type, Accept');

    if (($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'OPTIONS') {
        http_response_code(204);
        exit;
    }
}

/**
 * Надсилає JSON-відповідь із заданим HTTP-кодом.
 */
function sendJsonResponse(mixed $data, int $statusCode = 200): void
{
    http_response_code($statusCode);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
    exit;
}
