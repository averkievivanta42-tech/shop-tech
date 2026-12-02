<?php

declare(strict_types=1);

$backendDir = dirname(__DIR__);
$phpBin = PHP_BINARY;
$host = '127.0.0.1';
$port = 8099;
$baseUrl = "http://{$host}:{$port}";
$testDbPath = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'megatrend_smoke_' . getmypid() . '.sqlite';
$testDsn = 'sqlite:' . $testDbPath;

$env = array_merge($_ENV, getenv(), ['DB_DSN' => $testDsn]);

function runSeed(string $phpBin, string $backendDir, array $env): void
{
    $cmd = [
        $phpBin,
        $backendDir . DIRECTORY_SEPARATOR . 'bin' . DIRECTORY_SEPARATOR . 'init-db.php',
    ];
    $proc = proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $backendDir, $env);
    if (!is_resource($proc)) {
        throw new RuntimeException('Не вдалося запустити init-db.php');
    }
    $out = stream_get_contents($pipes[1]);
    $err = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    $code = proc_close($proc);
    if ($code !== 0) {
        throw new RuntimeException("init-db.php завершився з кодом {$code}: {$err} {$out}");
    }
}

function startServer(string $phpBin, string $backendDir, string $host, int $port, array $env): array
{
    $cmd = [
        $phpBin,
        '-S',
        "{$host}:{$port}",
        '-t',
        $backendDir . DIRECTORY_SEPARATOR . 'public',
    ];
    $proc = proc_open($cmd, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, $backendDir, $env);
    if (!is_resource($proc)) {
        throw new RuntimeException('Не вдалося запустити тестовий PHP-сервер');
    }

    $deadline = microtime(true) + 5.0;
    while (microtime(true) < $deadline) {
        $conn = @fsockopen($host, $port, $errno, $errstr, 0.2);
        if (is_resource($conn)) {
            fclose($conn);
            return [$proc, $pipes];
        }
        usleep(100_000);
    }

    proc_terminate($proc);
    throw new RuntimeException('Тестовий PHP-сервер не відповів за 5 секунд');
}

function httpRequest(string $method, string $url, ?string $rawBody = null, array $headers = []): array
{
    $headerLines = [];
    foreach ($headers as $k => $v) {
        $headerLines[] = "{$k}: {$v}";
    }

    $context = stream_context_create([
        'http' => [
            'method' => $method,
            'header' => implode("\r\n", $headerLines),
            'content' => $rawBody ?? '',
            'ignore_errors' => true,
            'timeout' => 5,
        ],
    ]);

    $body = file_get_contents($url, false, $context);
    $rawHeaders = $http_response_header ?? [];

    $status = 0;
    $parsedHeaders = [];
    foreach ($rawHeaders as $i => $line) {
        if ($i === 0 && preg_match('#HTTP/\S+\s+(\d{3})#', $line, $m)) {
            $status = (int) $m[1];
            continue;
        }
        if (str_contains($line, ':')) {
            [$name, $val] = explode(':', $line, 2);
            $parsedHeaders[strtolower(trim($name))] = trim($val);
        }
    }

    $json = null;
    if (is_string($body) && trim($body) !== '') {
        $decoded = json_decode($body, true);
        if (json_last_error() === JSON_ERROR_NONE) {
            $json = $decoded;
        }
    }

    return [
        'status' => $status,
        'headers' => $parsedHeaders,
        'body' => $body,
        'json' => $json,
    ];
}

$passed = 0;
$failed = 0;

function check(string $label, bool $condition, string $details = ''): void
{
    global $passed, $failed;
    if ($condition) {
        $passed++;
        echo "OK   {$label}\n";
    } else {
        $failed++;
        echo "FAIL {$label}" . ($details !== '' ? " ({$details})" : '') . "\n";
    }
}

$serverProc = null;
$serverPipes = [];

try {
    runSeed($phpBin, $backendDir, $env);
    [$serverProc, $serverPipes] = startServer($phpBin, $backendDir, $host, $port, $env);

    $res = httpRequest('GET', "{$baseUrl}/api/products");
    $allLocal = is_array($res['json']) && count($res['json']) === 38;
    if ($allLocal) {
        foreach ($res['json'] as $p) {
            if (!str_starts_with((string) ($p['image'] ?? ''), 'images/products/')) {
                $allLocal = false;
                break;
            }
        }
    }
    check('GET /api/products -> 200, 38 товарів, локальні фото', $res['status'] === 200 && $allLocal);

    $res = httpRequest('GET', "{$baseUrl}/api/products?category=" . rawurlencode('Ноутбуки'));
    $onlyLaptops = is_array($res['json']) && count($res['json']) > 0;
    if ($onlyLaptops) {
        foreach ($res['json'] as $p) {
            if (($p['category'] ?? '') !== 'Ноутбуки') {
                $onlyLaptops = false;
                break;
            }
        }
    }
    check('GET /api/products?category=Ноутбуки -> 200, лише ноутбуки', $res['status'] === 200 && $onlyLaptops);

    $sqli = rawurlencode("' OR '1'='1");
    $res = httpRequest('GET', "{$baseUrl}/api/products?category={$sqli}");
    check("SQL-ін'єкція в category -> 0 товарів", $res['status'] === 200 && is_array($res['json']) && count($res['json']) === 0);

    $res = httpRequest('GET', "{$baseUrl}/api/products/1");
    $firstPrice = $res['json']['price'] ?? 0;
    check('GET /api/products/1 -> 200 і товар id=1', $res['status'] === 200 && ($res['json']['id'] ?? null) === 1 && $firstPrice > 0);

    $res = httpRequest('GET', "{$baseUrl}/api/products/999");
    check('GET /api/products/999 -> 404', $res['status'] === 404 && isset($res['json']['error']));

    $res = httpRequest('GET', "{$baseUrl}/api/products/1/related");
    $relOk = $res['status'] === 200 && is_array($res['json']) && count($res['json']) > 0 && count($res['json']) <= 4;
    if ($relOk) {
        foreach ($res['json'] as $p) {
            if (($p['id'] ?? 0) === 1 || ($p['category'] ?? '') !== 'Ноутбуки') {
                $relOk = false;
                break;
            }
        }
    }
    check('GET /api/products/1/related -> 200, <= 4 товари тієї ж категорії', $relOk);

    $res = httpRequest('GET', "{$baseUrl}/api/products/999/related");
    check('GET /api/products/999/related -> 404', $res['status'] === 404);

    $orderPayload = json_encode([
        'customer' => [
            'fullName' => 'Іван Тест',
            'phone' => '+380671112233',
            'email' => 'ivan@example.com',
            'city' => 'Київ',
            'deliveryAddress' => 'Відділення 1',
        ],
        'items' => [
            ['id' => 1, 'quantity' => 2, 'price' => 1],
        ],
        'finalTotal' => 1,
    ], JSON_UNESCAPED_UNICODE);
    $res = httpRequest('POST', "{$baseUrl}/api/orders", $orderPayload, ['Content-Type' => 'application/json']);
    $expectedTotal = $firstPrice * 2;
    check(
        "POST /api/orders -> 201, сума з бази ({$expectedTotal}), не з клієнта",
        $res['status'] === 201 && ($res['json']['total'] ?? null) === $expectedTotal,
        'got status=' . $res['status'] . ' total=' . json_encode($res['json']['total'] ?? null)
    );

    $promoPayload = json_encode([
        'customer' => ['fullName' => 'Олена Тест', 'phone' => '+380671112233'],
        'items' => [['id' => 1, 'quantity' => 1]],
        'promoCode' => 'KPI10',
    ], JSON_UNESCAPED_UNICODE);
    $res = httpRequest('POST', "{$baseUrl}/api/orders", $promoPayload, ['Content-Type' => 'application/json']);
    $expectedPromoTotal = (int) ($firstPrice - round($firstPrice * 0.10));
    check(
        "POST /api/orders з KPI10 -> 201, сума {$expectedPromoTotal}",
        $res['status'] === 201 && ($res['json']['total'] ?? null) === $expectedPromoTotal
    );

    $res = httpRequest('POST', "{$baseUrl}/api/orders", '{}', ['Content-Type' => 'application/json']);
    check(
        'POST /api/orders з порожніми полями -> 422',
        $res['status'] === 422 && isset($res['json']['errors']['customer'], $res['json']['errors']['phone'], $res['json']['errors']['items'])
    );

    $res = httpRequest('POST', "{$baseUrl}/api/orders", '{bad json', ['Content-Type' => 'application/json']);
    check('POST /api/orders з битим JSON -> 400', $res['status'] === 400);

    $reviewPayload = json_encode([
        'productId' => 1,
        'author' => 'Тест Покупець',
        'rating' => 4,
        'text' => 'Добре працює',
    ], JSON_UNESCAPED_UNICODE);
    $res = httpRequest('POST', "{$baseUrl}/api/reviews", $reviewPayload, ['Content-Type' => 'application/json']);
    check('POST /api/reviews -> 201 і оновлений рейтинг', $res['status'] === 201 && ($res['json']['reviewsCount'] ?? 0) >= 2);

    $res = httpRequest('DELETE', "{$baseUrl}/api/products");
    check('DELETE /api/products -> 405 + Allow', $res['status'] === 405 && isset($res['headers']['allow']));

    $res = httpRequest('OPTIONS', "{$baseUrl}/api/products", null, ['Origin' => 'http://localhost:5173']);
    check(
        'OPTIONS /api/products -> 204 + CORS',
        $res['status'] === 204 && ($res['headers']['access-control-allow-origin'] ?? '') === 'http://localhost:5173'
    );
} finally {
    if (is_resource($serverProc)) {
        proc_terminate($serverProc);
        foreach ($serverPipes as $pipe) {
            if (is_resource($pipe)) {
                fclose($pipe);
            }
        }
        proc_close($serverProc);
    }
    if (is_file($testDbPath)) {
        @unlink($testDbPath);
    }
}

echo "\nРезультат: {$passed} пройдено, {$failed} провалено.\n";
exit($failed === 0 ? 0 : 1);
