<?php
declare(strict_types=1);

$allowedOrigins = [
    'http://localhost:5173',
    'http://127.0.0.1:5173',
    'http://localhost:4173',
    'http://127.0.0.1:4173',
];

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
header('Vary: Origin');

$origin = $_SERVER['HTTP_ORIGIN'] ?? '';

if (in_array($origin, $allowedOrigins, true)) {
    header('Access-Control-Allow-Origin: ' . $origin);
}

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($method === 'OPTIONS') {
    header('Access-Control-Allow-Methods: GET, POST, OPTIONS');
    header('Access-Control-Allow-Headers: Content-Type');
    http_response_code(204);
    exit;
}

if (!in_array($method, ['GET', 'POST'], true)) {
    header('Allow: GET, POST, OPTIONS');
    http_response_code(405);
    echo json_encode(['error' => 'Метод не дозволено'], JSON_UNESCAPED_UNICODE);
    exit;
}

function sendJson(array $payload, int $status = 200): never
{
    http_response_code($status);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function ensureCatalog(PDO $database): void
{
    $seed = [
        [
            'title' => 'Брови та вії',
            'services' => [
                ['name' => 'покраска брів', 'price' => 350, 'image' => '/services/brows-tint.JPG'],
                ['name' => 'ламінування брів', 'price' => 600, 'image' => '/services/brows-lamination.JPG'],
                ['name' => 'нарощення вій', 'price' => 850, 'image' => '/services/lashes-extensions.JPG'],
                ['name' => 'ламінування вій', 'price' => 650, 'image' => '/services/lashes-lamination.JPG'],
            ],
        ],
        [
            'title' => 'Макіяж та косметологія',
            'services' => [
                ['name' => 'макіяж', 'price' => 1100, 'image' => '/services/makeup.JPG'],
                ['name' => "ін'єкційні процедури", 'price' => 2500, 'image' => '/services/injections.JPG'],
                ['name' => 'чистка обличчя', 'price' => 950, 'image' => '/services/facial-cleaning.JPG'],
            ],
        ],
        [
            'title' => 'Нігті',
            'services' => [
                ['name' => 'манікюр', 'price' => 650, 'image' => '/services/manicure.JPG'],
                ['name' => 'педикюр', 'price' => 800, 'image' => '/services/pedicure.JPG'],
            ],
        ],
        [
            'title' => 'Волосся',
            'services' => [
                ['name' => 'зачіски', 'price' => 900, 'image' => '/services/hair-styling.JPG'],
                ['name' => 'фарбування волосся', 'price' => 1800, 'image' => '/services/hair-coloring.JPG'],
                ['name' => 'кератин волосся', 'price' => 2200, 'image' => '/services/hair-keratin.JPG'],
                ['name' => 'нарощення волосся', 'price' => 3500, 'image' => '/services/hair-extensions.JPG'],
            ],
        ],
    ];

    $database->exec('CREATE TABLE IF NOT EXISTS categories (
        id INTEGER PRIMARY KEY,
        title TEXT NOT NULL UNIQUE,
        sort_order INTEGER NOT NULL UNIQUE
    )');
    $database->exec('CREATE TABLE IF NOT EXISTS services (
        id INTEGER PRIMARY KEY,
        category_id INTEGER NOT NULL REFERENCES categories(id) ON DELETE CASCADE,
        title TEXT NOT NULL,
        sort_order INTEGER NOT NULL,
        UNIQUE(category_id, title),
        UNIQUE(category_id, sort_order)
    )');
    $database->exec('CREATE TABLE IF NOT EXISTS studio_metadata (
        id INTEGER PRIMARY KEY CHECK (id = 1),
        name TEXT NOT NULL,
        description TEXT NOT NULL
    )');

    $serviceColumns = array_column($database->query('PRAGMA table_info(services)')->fetchAll(), 'name');

    if (!in_array('price', $serviceColumns, true)) {
        $database->exec('ALTER TABLE services ADD COLUMN price INTEGER NOT NULL DEFAULT 0');
    }

    if (!in_array('image_path', $serviceColumns, true)) {
        $database->exec("ALTER TABLE services ADD COLUMN image_path TEXT NOT NULL DEFAULT ''");
    }

    $database->exec('CREATE TABLE IF NOT EXISTS bookings (
        id INTEGER PRIMARY KEY AUTOINCREMENT,
        booking_date TEXT NOT NULL UNIQUE,
        customer_name TEXT NOT NULL,
        phone TEXT NOT NULL,
        services_json TEXT NOT NULL,
        total_amount INTEGER NOT NULL CHECK (total_amount >= 0),
        created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
    )');

    $database->beginTransaction();
    $database->exec('UPDATE categories SET sort_order = sort_order + 1000');
    $database->exec('UPDATE services SET sort_order = sort_order + 1000');

    $findCategory = $database->prepare('SELECT id FROM categories WHERE title = :title');
    $insertCategory = $database->prepare('INSERT INTO categories (title, sort_order) VALUES (:title, :sort_order)');
    $updateCategory = $database->prepare('UPDATE categories SET sort_order = :sort_order WHERE id = :id');
    $findService = $database->prepare('SELECT id FROM services WHERE category_id = :category_id AND title = :title');
    $insertService = $database->prepare('INSERT INTO services (category_id, title, sort_order, price, image_path)
        VALUES (:category_id, :title, :sort_order, :price, :image_path)');
    $updateService = $database->prepare('UPDATE services
        SET sort_order = :sort_order, price = :price, image_path = :image_path
        WHERE id = :id');

    foreach ($seed as $categoryIndex => $category) {
        $findCategory->execute(['title' => $category['title']]);
        $categoryId = $findCategory->fetchColumn();

        if ($categoryId === false) {
            $insertCategory->execute([
                'title' => $category['title'],
                'sort_order' => $categoryIndex + 1,
            ]);
            $categoryId = (int) $database->lastInsertId();
        } else {
            $categoryId = (int) $categoryId;
            $updateCategory->execute([
                'sort_order' => $categoryIndex + 1,
                'id' => $categoryId,
            ]);
        }

        foreach ($category['services'] as $serviceIndex => $service) {
            $findService->execute([
                'category_id' => $categoryId,
                'title' => $service['name'],
            ]);
            $serviceId = $findService->fetchColumn();
            $serviceData = [
                'category_id' => $categoryId,
                'title' => $service['name'],
                'sort_order' => $serviceIndex + 1,
                'price' => $service['price'],
                'image_path' => $service['image'],
            ];

            if ($serviceId === false) {
                $insertService->execute($serviceData);
            } else {
                $updateService->execute([
                    'sort_order' => $serviceIndex + 1,
                    'price' => $service['price'],
                    'image_path' => $service['image'],
                    'id' => (int) $serviceId,
                ]);
            }
        }

        $serviceNames = array_column($category['services'], 'name');
        $placeholders = implode(',', array_fill(0, count($serviceNames), '?'));
        $deleteExtraServices = $database->prepare(
            "DELETE FROM services WHERE category_id = ? AND title NOT IN ($placeholders)"
        );
        $deleteExtraServices->execute([$categoryId, ...$serviceNames]);
    }

    $categoryTitles = array_column($seed, 'title');
    $categoryPlaceholders = implode(',', array_fill(0, count($categoryTitles), '?'));
    $deleteExtraCategories = $database->prepare(
        "DELETE FROM categories WHERE title NOT IN ($categoryPlaceholders)"
    );
    $deleteExtraCategories->execute($categoryTitles);

    $metadata = $database->prepare('INSERT OR IGNORE INTO studio_metadata (id, name, description)
        VALUES (1, :name, :description)');
    $metadata->execute([
        'name' => 'VERIA • Beauty Studio',
        'description' => 'Вітаємо у VERIA • Beauty Studio. Оберіть категорію, щоб переглянути послуги.',
    ]);

    $database->commit();
}

function getBookedDates(PDO $database): array
{
    return $database->query('SELECT booking_date FROM bookings ORDER BY booking_date')
        ->fetchAll(PDO::FETCH_COLUMN);
}

$databasePath = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'data' . DIRECTORY_SEPARATOR . 'veria.sqlite';

try {
    $database = new PDO('sqlite:' . $databasePath, null, null, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);
    $database->exec('PRAGMA foreign_keys = ON');
    ensureCatalog($database);

    if ($method === 'GET') {
        $studio = $database->query(
            'SELECT name, description FROM studio_metadata WHERE id = 1'
        )->fetch();
        $categoryRows = $database->query(
            'SELECT id, title FROM categories ORDER BY sort_order'
        )->fetchAll();
        $serviceQuery = $database->prepare(
            'SELECT id, title AS name, price, image_path AS image
            FROM services WHERE category_id = :category_id ORDER BY sort_order'
        );
        $categories = [];

        foreach ($categoryRows as $category) {
            $serviceQuery->execute(['category_id' => $category['id']]);
            $categories[] = [
                'title' => $category['title'],
                'services' => $serviceQuery->fetchAll(),
            ];
        }

        sendJson([
            'name' => $studio['name'],
            'description' => $studio['description'],
            'categories' => $categories,
            'bookedDates' => getBookedDates($database),
        ]);
    }

    try {
        $payload = json_decode(file_get_contents('php://input'), true, 512, JSON_THROW_ON_ERROR);
    } catch (JsonException) {
        sendJson(['error' => 'Надішліть дані запису у форматі JSON.'], 400);
    }

    if (!is_array($payload)) {
        sendJson(['error' => 'Дані запису мають бути JSON-об’єктом.'], 400);
    }

    $bookingDate = $payload['date'] ?? '';
    $customerName = trim((string) ($payload['name'] ?? ''));
    $phone = trim((string) ($payload['phone'] ?? ''));
    $serviceIds = $payload['serviceIds'] ?? null;
    $date = is_string($bookingDate) ? DateTimeImmutable::createFromFormat('!Y-m-d', $bookingDate) : false;
    $dateErrors = DateTimeImmutable::getLastErrors();

    if (
        $date === false
        || $date->format('Y-m-d') !== $bookingDate
        || ($dateErrors !== false && ($dateErrors['warning_count'] > 0 || $dateErrors['error_count'] > 0))
    ) {
        sendJson(['error' => 'Оберіть коректну дату запису.'], 400);
    }

    if ($customerName === '' || mb_strlen($customerName) > 120 || $phone === '' || mb_strlen($phone) > 40) {
        sendJson(['error' => 'Вкажіть ім’я та коректний номер телефону.'], 400);
    }

    if (!is_array($serviceIds) || $serviceIds === []) {
        sendJson(['error' => 'Додайте до запису хоча б одну послугу.'], 400);
    }

    $normalizedIds = [];

    foreach ($serviceIds as $serviceId) {
        if (!is_int($serviceId) || $serviceId < 1) {
            sendJson(['error' => 'Список послуг містить некоректний ідентифікатор.'], 400);
        }
        $normalizedIds[$serviceId] = $serviceId;
    }

    $normalizedIds = array_values($normalizedIds);
    $placeholders = implode(',', array_fill(0, count($normalizedIds), '?'));
    $serviceLookup = $database->prepare(
        "SELECT id, title AS name, price FROM services WHERE id IN ($placeholders)"
    );
    $serviceLookup->execute($normalizedIds);
    $serviceRows = $serviceLookup->fetchAll();

    if (count($serviceRows) !== count($normalizedIds)) {
        sendJson(['error' => 'Одна або кілька обраних послуг більше недоступні. Оновіть каталог.'], 400);
    }

    $servicesById = [];
    foreach ($serviceRows as $service) {
        $servicesById[(int) $service['id']] = $service;
    }

    $selectedServices = [];
    $totalAmount = 0;
    foreach ($normalizedIds as $serviceId) {
        $service = $servicesById[$serviceId];
        $selectedServices[] = [
            'id' => $serviceId,
            'name' => $service['name'],
            'price' => (int) $service['price'],
        ];
        $totalAmount += (int) $service['price'];
    }

    $database->beginTransaction();
    $existingDate = $database->prepare('SELECT 1 FROM bookings WHERE booking_date = :booking_date');
    $existingDate->execute(['booking_date' => $bookingDate]);

    if ($existingDate->fetchColumn() !== false) {
        $database->rollBack();
        sendJson([
            'error' => 'Ця дата вже зайнята. Будь ласка, оберіть інший день.',
            'bookedDates' => getBookedDates($database),
        ], 409);
    }

    $insertBooking = $database->prepare('INSERT INTO bookings
        (booking_date, customer_name, phone, services_json, total_amount)
        VALUES (:booking_date, :customer_name, :phone, :services_json, :total_amount)');
    $insertBooking->execute([
        'booking_date' => $bookingDate,
        'customer_name' => $customerName,
        'phone' => $phone,
        'services_json' => json_encode($selectedServices, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
        'total_amount' => $totalAmount,
    ]);
    $database->commit();

    sendJson([
        'message' => 'Запис успішно оформлено.',
        'bookedDates' => getBookedDates($database),
    ], 201);
} catch (PDOException $error) {
    if (isset($database) && $database->inTransaction()) {
        $database->rollBack();
    }

    if ($method === 'POST' && isset($database, $bookingDate) && is_string($bookingDate)) {
        $conflict = $database->prepare('SELECT 1 FROM bookings WHERE booking_date = :booking_date');
        $conflict->execute(['booking_date' => $bookingDate]);

        if ($conflict->fetchColumn() !== false) {
            sendJson([
                'error' => 'Ця дата вже зайнята. Будь ласка, оберіть інший день.',
                'bookedDates' => getBookedDates($database),
            ], 409);
        }
    }

    sendJson([
        'error' => $method === 'POST'
            ? 'Не вдалося зберегти запис. Спробуйте ще раз.'
            : 'Не вдалося завантажити каталог послуг.',
    ], 500);
} catch (Throwable) {
    if (isset($database) && $database->inTransaction()) {
        $database->rollBack();
    }

    sendJson([
        'error' => $method === 'POST'
            ? 'Не вдалося обробити запис. Спробуйте ще раз.'
            : 'Не вдалося завантажити каталог послуг.',
    ], 500);
}