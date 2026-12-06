<?php
declare(strict_types=1);

$root = dirname(__DIR__);
$baseUrl = 'http://localhost:8000/api/';
$dbPath = $root . DIRECTORY_SEPARATOR . 'data' . DIRECTORY_SEPARATOR . 'veria.sqlite';
$temporaryServer = null;
$temporaryServerLog = null;
$temporaryDate = null;
$failures = [];

function request(string $url, string $method = 'GET', ?string $body = null, array $headers = []): array
{
    $requestHeaders = $headers;
    $requestHeaders[] = 'Connection: close';

    $options = [
        'http' => [
            'method' => $method,
            'header' => implode("\r\n", $requestHeaders),
            'content' => $body ?? '',
            'ignore_errors' => true,
            'timeout' => 5,
        ],
    ];

    $context = stream_context_create($options);
    $rawHeaders = [];
    set_error_handler(static function (): bool {
        return true;
    });
    $responseBody = file_get_contents($url, false, $context);
    restore_error_handler();

    if (isset($http_response_header) && is_array($http_response_header)) {
        $rawHeaders = $http_response_header;
    }

    $status = 0;
    if (isset($rawHeaders[0]) && preg_match('/\s([0-9]{3})\s/', $rawHeaders[0], $matches) === 1) {
        $status = (int) $matches[1];
    }

    $headersByName = [];
    foreach ($rawHeaders as $line) {
        $separator = strpos($line, ':');
        if ($separator !== false) {
            $name = strtolower(trim(substr($line, 0, $separator)));
            $value = trim(substr($line, $separator + 1));
            $headersByName[$name][] = $value;
        }
    }

    return [
        'status' => $status,
        'headers' => $headersByName,
        'body' => $responseBody === false ? '' : $responseBody,
    ];
}

function assertTrue(bool $condition, string $message, array &$failures): void
{
    if ($condition) {
        echo "PASS: {$message}" . PHP_EOL;
        return;
    }

    echo "FAIL: {$message}" . PHP_EOL;
    $failures[] = $message;
}

function decodeJson(string $body): ?array
{
    try {
        $decoded = json_decode($body, true, 512, JSON_THROW_ON_ERROR);
        return is_array($decoded) ? $decoded : null;
    } catch (JsonException) {
        return null;
    }
}

function hasHeader(array $response, string $name): bool
{
    return isset($response['headers'][strtolower($name)]);
}

function headerValue(array $response, string $name): ?string
{
    $values = $response['headers'][strtolower($name)] ?? null;
    return is_array($values) ? implode(', ', $values) : null;
}

function shutdownServer($process): void
{
    if (!is_resource($process)) {
        return;
    }

    proc_terminate($process);

    for ($attempt = 0; $attempt < 20; $attempt++) {
        $status = proc_get_status($process);
        if (!$status['running']) {
            break;
        }
        usleep(100000);
    }

    proc_close($process);
}

try {
    $probe = request($baseUrl, 'GET', null, ['Accept: application/json']);

    if ($probe['status'] === 0) {
        $temporaryServerLog = tempnam(sys_get_temp_dir(), 'veria-api-');
        $descriptors = [
            0 => ['pipe', 'r'],
            1 => ['file', $temporaryServerLog, 'a'],
            2 => ['file', $temporaryServerLog, 'a'],
        ];

        $temporaryServer = proc_open(
            [PHP_BINARY, '-S', '127.0.0.1:8000', '-t', $root],
            $descriptors,
            $pipes,
            $root
        );

        if (!is_resource($temporaryServer)) {
            throw new RuntimeException('Не вдалося запустити тимчасовий PHP-сервер.');
        }

        $started = false;
        for ($attempt = 0; $attempt < 40; $attempt++) {
            usleep(100000);
            $probe = request($baseUrl, 'GET', null, ['Accept: application/json']);
            if ($probe['status'] === 200) {
                $started = true;
                break;
            }
        }

        if (!$started) {
            throw new RuntimeException('Тимчасовий PHP-сервер не відповів протягом очікуваного часу.');
        }

        echo "INFO: тимчасовий сервер запущено для smoke-тесту." . PHP_EOL;
    }

    $getResponse = request($baseUrl, 'GET', null, ['Accept: application/json']);
    assertTrue($getResponse['status'] === 200, 'GET повертає 200 OK', $failures);

    $catalog = decodeJson($getResponse['body']);
    assertTrue($catalog !== null, 'GET повертає валідний JSON', $failures);

    if ($catalog !== null) {
        assertTrue(isset($catalog['name']) && is_string($catalog['name']), 'GET містить рядкове поле name', $failures);
        assertTrue(isset($catalog['description']) && is_string($catalog['description']), 'GET містить рядкове поле description', $failures);
        assertTrue(isset($catalog['categories']) && is_array($catalog['categories']), 'GET містить масив categories', $failures);
        assertTrue(isset($catalog['bookedDates']) && is_array($catalog['bookedDates']), 'GET містить масив bookedDates', $failures);

        $validCategories = is_array($catalog['categories'] ?? null) && count($catalog['categories']) > 0;
        if ($validCategories) {
            foreach ($catalog['categories'] as $category) {
                if (!is_array($category)
                    || !isset($category['title'], $category['services'])
                    || !is_string($category['title'])
                    || !is_array($category['services'])) {
                    $validCategories = false;
                    break;
                }

                foreach ($category['services'] as $service) {
                    if (!is_array($service)
                        || !isset($service['id'], $service['name'], $service['price'], $service['image'])
                        || !is_int($service['id'])
                        || $service['id'] < 1
                        || !is_string($service['name'])
                        || !is_int($service['price'])
                        || $service['price'] < 0
                        || !is_string($service['image'])) {
                        $validCategories = false;
                        break 2;
                    }
                }
            }
        }
        assertTrue($validCategories, 'категорії й послуги мають очікувану структуру та типи', $failures);

        $validDates = true;
        foreach ($catalog['bookedDates'] ?? [] as $date) {
            if (!is_string($date)
                || preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) !== 1
                || DateTimeImmutable::createFromFormat('!Y-m-d', $date) === false
                || DateTimeImmutable::createFromFormat('!Y-m-d', $date)->format('Y-m-d') !== $date) {
                $validDates = false;
                break;
            }
        }
        assertTrue($validDates, 'зайняті дати є рядками у форматі YYYY-MM-DD', $failures);
    }

    $injectionUrl = $baseUrl . '?search=' . rawurlencode("' OR '1'='1");
    $injectionResponse = request($injectionUrl, 'GET', null, ['Accept: application/json']);
    $injectionCatalog = decodeJson($injectionResponse['body']);

    assertTrue($injectionResponse['status'] === 200, 'рядок "\' OR \'1\'=\'1" не ламає GET-запит', $failures);
    assertTrue($injectionCatalog !== null, 'GET із небезпечним рядком повертає валідний JSON', $failures);

    if ($catalog !== null && $injectionCatalog !== null) {
        assertTrue(
            ($catalog['categories'] ?? null) === ($injectionCatalog['categories'] ?? null)
            && ($catalog['bookedDates'] ?? null) === ($injectionCatalog['bookedDates'] ?? null),
            'рядок "\' OR \'1\'=\'1" не повертає зайвих записів',
            $failures
        );
    }

    $emptyPost = request(
        $baseUrl,
        'POST',
        json_encode(['date' => '', 'name' => '', 'phone' => '', 'serviceIds' => []], JSON_UNESCAPED_UNICODE),
        ['Content-Type: application/json', 'Accept: application/json']
    );
    assertTrue(
        in_array($emptyPost['status'], [400, 422], true),
        'POST з порожніми полями повертає 400 або 422',
        $failures
    );

    $invalidPost = request(
        $baseUrl,
        'POST',
        json_encode([
            'date' => 'not-a-date',
            'name' => 'Smoke Test',
            'phone' => '+380501234567',
            'serviceIds' => ['OR 1=1'],
        ], JSON_UNESCAPED_UNICODE),
        ['Content-Type: application/json', 'Accept: application/json']
    );
    assertTrue(
        in_array($invalidPost['status'], [400, 422], true),
        'POST з некоректними полями повертає 400 або 422',
        $failures
    );

    $db = new PDO('sqlite:' . $dbPath);
    $db->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    $getResponseForDates = request($baseUrl, 'GET', null, ['Accept: application/json']);
    $latestCatalog = decodeJson($getResponseForDates['body']);
    $bookedDates = is_array($latestCatalog) && is_array($latestCatalog['bookedDates'] ?? null)
        ? $latestCatalog['bookedDates']
        : [];

    $conflictDate = $bookedDates[0] ?? null;

    if (!is_string($conflictDate) || $conflictDate === '') {
        $temporaryDate = '2099-12-31';
        $occupied = $db->prepare('SELECT 1 FROM bookings WHERE booking_date = :date');
        $occupied->execute(['date' => $temporaryDate]);

        if ($occupied->fetchColumn() !== false) {
            $temporaryDate = '2099-12-30';
        }

        $insert = $db->prepare('INSERT INTO bookings
            (booking_date, customer_name, phone, services_json, total_amount)
            VALUES (:date, :name, :phone, :services, 0)');
        $insert->execute([
            'date' => $temporaryDate,
            'name' => 'Smoke Test Cleanup',
            'phone' => '+380000000000',
            'services' => '[]',
        ]);
        $conflictDate = $temporaryDate;
    }

    $conflictPost = request(
        $baseUrl,
        'POST',
        json_encode([
            'date' => $conflictDate,
            'name' => 'Smoke Test',
            'phone' => '+380501234567',
            'serviceIds' => [1],
        ], JSON_UNESCAPED_UNICODE),
        ['Content-Type: application/json', 'Accept: application/json']
    );

    assertTrue($conflictPost['status'] === 409, 'POST на вже зайняту дату повертає 409 Conflict', $failures);

    $conflictJson = decodeJson($conflictPost['body']);
    assertTrue(
        $conflictJson !== null && isset($conflictJson['error']) && is_string($conflictJson['error']),
        '409-відповідь містить текстову помилку',
        $failures
    );

    $optionsResponse = request(
        $baseUrl,
        'OPTIONS',
        null,
        [
            'Origin: http://localhost:5173',
            'Access-Control-Request-Method: POST',
            'Access-Control-Request-Headers: Content-Type',
        ]
    );

    assertTrue($optionsResponse['status'] === 204, 'OPTIONS повертає 204 No Content', $failures);
    assertTrue(
        headerValue($optionsResponse, 'Access-Control-Allow-Origin') === 'http://localhost:5173',
        'OPTIONS повертає дозволений Access-Control-Allow-Origin',
        $failures
    );
    assertTrue(
        headerValue($optionsResponse, 'Access-Control-Allow-Methods') === 'GET, POST, OPTIONS',
        'OPTIONS повертає Access-Control-Allow-Methods',
        $failures
    );
    assertTrue(
        headerValue($optionsResponse, 'Access-Control-Allow-Headers') === 'Content-Type',
        'OPTIONS повертає Access-Control-Allow-Headers',
        $failures
    );

    $deleteResponse = request($baseUrl, 'DELETE', null, ['Origin: http://localhost:5173']);
    assertTrue($deleteResponse['status'] === 405, 'DELETE повертає 405 Method Not Allowed', $failures);
    assertTrue(
        headerValue($deleteResponse, 'Allow') === 'GET, POST, OPTIONS',
        '405-відповідь містить заголовок Allow',
        $failures
    );
} catch (Throwable $error) {
    $failures[] = $error->getMessage();
    fwrite(STDERR, 'FAIL: ' . $error->getMessage() . PHP_EOL);
} finally {
    if ($temporaryDate !== null) {
        try {
            $cleanupDb = new PDO('sqlite:' . $dbPath);
            $cleanupDb->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
            $delete = $cleanupDb->prepare('DELETE FROM bookings WHERE booking_date = :date AND customer_name = :name');
            $delete->execute([
                'date' => $temporaryDate,
                'name' => 'Smoke Test Cleanup',
            ]);
        } catch (Throwable $cleanupError) {
            $failures[] = 'Не вдалося очистити тестову бронювання: ' . $cleanupError->getMessage();
        }
    }

    if (is_resource($temporaryServer)) {
        shutdownServer($temporaryServer);
        echo "INFO: тимчасовий сервер зупинено." . PHP_EOL;
    }

    if ($temporaryServerLog !== null) {
        @unlink($temporaryServerLog);
    }
}

if ($failures !== []) {
    fwrite(STDERR, PHP_EOL . 'Smoke-тест завершився з помилками: ' . count($failures) . PHP_EOL);
    exit(1);
}

echo PHP_EOL . 'Усі smoke-перевірки пройдено.' . PHP_EOL;
exit(0);
