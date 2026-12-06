# Контракт API VERIA • Beauty Studio

## Загальні відомості

- **Базовий URL:** `http://localhost:8000/api/`
- **Реалізація:** `api/index.php`
- **База даних:** `data/veria.sqlite` (SQLite)
- **Формат даних:** JSON
- **Заголовок відповіді:** `Content-Type: application/json; charset=utf-8`
- **Кешування:** `Cache-Control: no-store`
- **Кодування тексту:** UTF-8
- **Авторизація:** відсутня

Усі тіло-відповіді кодуються через `json_encode(..., JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)`, тому кирилиця не екранується.

## Підтримувані методи

| Метод | Дія | Успішний статус |
|---|---|---|
| `GET` | Завантажити каталог студії та зайняті дати | `200 OK` |
| `POST` | Створити запис на послуги | `201 Created` |
| `OPTIONS` | CORS preflight-запит | `204 No Content` |

Будь-який інший HTTP-метод повертає `405 Method Not Allowed`. Для кодувань помилок сервера також можуть бути використані `500 Internal Server Error` та `409 Conflict`.

## CORS

Сервер надсилає `Access-Control-Allow-Origin` лише для таких Origin:

- `http://localhost:5173`
- `http://127.0.0.1:5173`
- `http://localhost:4173`
- `http://127.0.0.1:4173`

Додаткові заголовки:

- `Vary: Origin`
- `Access-Control-Allow-Methods: GET, POST, OPTIONS`
- `Access-Control-Allow-Headers: Content-Type`

`OPTIONS` не читає тіло запиту і завжди завершується `204`, якщо метод визначено як `OPTIONS`.

# `GET http://localhost:8000/api/`

Завантажує дані студії, категорії послуг, послуги з цінами й шляхами до зображень, а також усі зареєстровані дати записів.

Параметри запиту:

- параметри рядка запиту не використовуються;
- тіло запиту не використовується;
- необов’язковий заголовок: `Accept: application/json`.

## Приклад успішної відповіді — `200 OK`

```json
{
  "name": "VERIA • Beauty Studio",
  "description": "Вітаємо у VERIA • Beauty Studio. Оберіть категорію, щоб переглянути послуги.",
  "categories": [
    {
      "title": "Брови та вії",
      "services": [
        {
          "id": 1,
          "name": "покраска брів",
          "price": 350,
          "image": "/services/brows-tint.JPG"
        },
        {
          "id": 2,
          "name": "ламінування брів",
          "price": 600,
          "image": "/services/brows-lamination.JPG"
        }
      ]
    }
  ],
  "bookedDates": ["2026-12-19"]
}
```

Повна структура поля `categories`:

```json
[
  {
    "title": "Брови та вії",
    "services": [
      { "id": 1, "name": "покраска брів", "price": 350, "image": "/services/brows-tint.JPG" },
      { "id": 2, "name": "ламінування брів", "price": 600, "image": "/services/brows-lamination.JPG" },
      { "id": 3, "name": "нарощення вій", "price": 850, "image": "/services/lashes-extensions.JPG" },
      { "id": 4, "name": "ламінування вій", "price": 650, "image": "/services/lashes-lamination.JPG" }
    ]
  },
  {
    "title": "Макіяж та косметологія",
    "services": [
      { "id": 5, "name": "макіяж", "price": 1100, "image": "/services/makeup.JPG" },
      { "id": 6, "name": "ін'єкційні процедури", "price": 2500, "image": "/services/injections.JPG" },
      { "id": 7, "name": "чистка обличчя", "price": 950, "image": "/services/facial-cleaning.JPG" }
    ]
  },
  {
    "title": "Нігті",
    "services": [
      { "id": 8, "name": "манікюр", "price": 650, "image": "/services/manicure.JPG" },
      { "id": 9, "name": "педикюр", "price": 800, "image": "/services/pedicure.JPG" }
    ]
  },
  {
    "title": "Волосся",
    "services": [
      { "id": 10, "name": "зачіски", "price": 900, "image": "/services/hair-styling.JPG" },
      { "id": 11, "name": "фарбування волосся", "price": 1800, "image": "/services/hair-coloring.JPG" },
      { "id": 12, "name": "кератин волосся", "price": 2200, "image": "/services/hair-keratin.JPG" },
      { "id": 13, "name": "нарощення волосся", "price": 3500, "image": "/services/hair-extensions.JPG" }
    ]
  }
]
```

Типи даних:

- `name`: рядок;
- `description`: рядок;
- `categories`: масив об’єктів;
- `category.title`: рядок;
- `category.services`: масив об’єктів;
- `service.id`: ціле додатне число;
- `service.name`: рядок;
- `service.price`: ціле невід’ємне число;
- `service.image`: рядок із шляхом `/services/...`;
- `bookedDates`: масив рядків у форматі `YYYY-MM-DD`, відсортованих за зростанням.

### Помилка завантаження каталогу — `500 Internal Server Error`

```json
{
  "error": "Не вдалося завантажити каталог послуг."
}
```

Цей статус повертається при помилці підключення до SQLite або під час виконання іншої невідкладної помилки бекенду.

# `POST http://localhost:8000/api/`

Створює новий запис у таблиці `bookings`.

## Заголовки

```http
Content-Type: application/json
Accept: application/json
```

`Content-Type` перевіряється неявно форматом тіла: сервер завжди читає сирий вміст із `php://input` і намагається декодувати JSON. Відсутність заголовка не перетворює тіло автоматично в масив запиту; тіло все одно має бути коректним JSON.

## Тіло запиту

```json
{
  "date": "2027-01-15",
  "name": "Олена Іваненко",
  "phone": "+380501234567",
  "serviceIds": [1, 2]
}
```

| Поле | Тип | Обов’язкове | Правила |
|---|---:|:---:|---|
| `date` | string | так | Точний формат `YYYY-MM-DD`; має бути календарно коректною датою |
| `name` | string | так | Після `trim()` не порожнє, максимум 120 символів |
| `phone` | string | так | Після `trim()` не порожнє, максимум 40 символів; формат телефону не перевіряється |
| `serviceIds` | integer array | так | Не порожній масив; кожен елемент — ціле число більше `0` |

Дублікати `serviceIds` автоматично де-дублікуються за ідентифікатором. Наприклад, `[1, 1, 2]` обробляється як `[1, 2]`.

Назви та ціни послуг сервер отримує з таблиці `services` за переданими ID. Загальна сума рахується на сервері й зберігається в `total_amount`; клієнт не надсилає суму.

## Успішне створення — `201 Created`

```json
{
  "message": "Запис успішно оформлено.",
  "bookedDates": [
    "2026-12-19",
    "2027-01-15"
  ]
}
```

`bookedDates` є актуальним списком усіх зайнятих дат після вставки запису.

## Конфлікт дати — `409 Conflict`

Для вже зареєстрованої дати:

```http
POST /api/

{
  "date": "2026-12-19",
  "name": "Олена Іваненко",
  "phone": "+380501234567",
  "serviceIds": [1]
}
```

Відповідь:

```json
{
  "error": "Ця дата вже зайнята. Будь ласка, оберіть інший день.",
  "bookedDates": ["2026-12-19"]
}
```

Конфлікт визначається унікальним полем `booking_date` таблиці `bookings`. Стан транзакції відкатується при конфлікті.

## Некоректний JSON або тіло не є об’єктом — `400 Bad Request`

Некоректний синтаксис JSON:

```json
{
  "error": "Надішліть дані запису у форматі JSON."
}
```

Коректний JSON-масив замість об’єкта:

```json
[
  { "date": "2027-01-15" }
]
```

Відповідь:

```json
{
  "error": "Дані запису мають бути JSON-об’єктом."
}
```

## Некоректна дата — `400 Bad Request`

При порожньому або некоректному значенні `date`, некоректному місяці/дні або невідповідності формату:

```json
{
  "error": "Оберіть коректну дату запису."
}
```

## Некоректні ім’я або телефон — `400 Bad Request`

```json
{
  "error": "Вкажіть ім’я та коректний номер телефону."
}
```

Ця помилка виникає, якщо після `trim()` ім’я або телефон порожні, ім’я довше 120 символів або телефон довший 40 символів.

## Відсутній або порожній список послуг — `400 Bad Request`

```json
{
  "error": "Додайте до запису хоча б одну послугу."
}
```

## Некоректний ID послуги — `400 Bad Request`

Для рядкового ID, нуля, від’ємного числа, дробу або іншого нецілого значення:

```json
{
  "error": "Список послуг містить некоректний ідентифікатор."
}
```

Приклад некоректного запиту:

```json
{
  "date": "2027-01-16",
  "name": "Олена",
  "phone": "+380501234567",
  "serviceIds": [1, "2"]
}
```

## Послуга відсутня в каталозі — `400 Bad Request`

Якщо кількість знайдених записів не дорівнює кількості унікальних переданих ID:

```json
{
  "error": "Одна або кілька обраних послуг більше недоступні. Оновіть каталог."
}
```

## Помилка збереження запису — `500 Internal Server Error`

Для помилки SQLite під час обробки `POST`:

```json
{
  "error": "Не вдалося зберегти запис. Спробуйте ще раз."
}
```

Якщо конфлікт дати одночасно виявлено через повторну перевірку після `PDOException`, сервер повертає `409` з масивом `bookedDates` замість `500`.

Для інших непередбачуваних помилок PHP:

```json
{
  "error": "Не вдалося обробити запис. Спробуйте ще раз."
}
```

# `OPTIONS http://localhost:8000/api/`

Preflight-запит браузера.

Приклад заголовків запиту:

```http
Origin: http://localhost:5173
Access-Control-Request-Method: POST
Access-Control-Request-Headers: Content-Type
```

Відповідь: `204 No Content`. Тіло відповіді порожнє.

Заголовки відповіді:

```http
Content-Type: application/json; charset=utf-8
Cache-Control: no-store
Vary: Origin
Access-Control-Allow-Origin: http://localhost:5173
Access-Control-Allow-Methods: GET, POST, OPTIONS
Access-Control-Allow-Headers: Content-Type
```

# Непідтримувані HTTP-методи

При `PUT`, `PATCH`, `DELETE`, `HEAD` або будь-якому іншому методі, крім `GET`, `POST`, `OPTIONS`:

`405 Method Not Allowed`

```json
{
  "error": "Метод не дозволено"
}
```

Заголовок:

```http
Allow: GET, POST, OPTIONS
```

# Повний реєстр статусів

| Статус | Метод | Коли повертається |
|---|---|---|
| `200 OK` | `GET` | Каталог успішно прочитано з SQLite |
| `201 Created` | `POST` | Запис успішно вставлено в `bookings` |
| `204 No Content` | `OPTIONS` | CORS preflight оброблено; тіла немає |
| `400 Bad Request` | `POST` | Некоректний JSON, не об’єкт, некоректна дата, ім’я/телефон, список або ID послуг |
| `405 Method Not Allowed` | Інший метод | Метод відсутній у списку підтримуваних |
| `409 Conflict` | `POST` | Дата вже існує в таблиці `bookings` |
| `500 Internal Server Error` | `GET` або `POST` | Помилка SQLite або інша помилка виконання |

`422 Unprocessable Entity` у поточній реалізації **не використовується**. Усі помилки валідності даних у цьому API наразі повертають `400 Bad Request`, а бізнес-конфлікт зайнятої дати повертає `409 Conflict`.

# Модель бази даних

API автоматично викликає `ensureCatalog()` при кожному запиті після підключення до SQLite. Функція створює таблиці за відсутності, доповнює схему послуг колонками `price` та `image_path`, оновлює початковий каталог і гарантує наявність метаданих студії.

## `categories`

```sql
id INTEGER PRIMARY KEY
title TEXT NOT NULL UNIQUE
sort_order INTEGER NOT NULL UNIQUE
```

## `services`

```sql
id INTEGER PRIMARY KEY
category_id INTEGER NOT NULL REFERENCES categories(id) ON DELETE CASCADE
title TEXT NOT NULL
sort_order INTEGER NOT NULL
price INTEGER NOT NULL DEFAULT 0
image_path TEXT NOT NULL DEFAULT ''
UNIQUE(category_id, title)
UNIQUE(category_id, sort_order)
```

## `studio_metadata`

```sql
id INTEGER PRIMARY KEY CHECK (id = 1)
name TEXT NOT NULL
description TEXT NOT NULL
```

На практиці рядок метаданих має `id = 1`.

## `bookings`

```sql
id INTEGER PRIMARY KEY AUTOINCREMENT
booking_date TEXT NOT NULL UNIQUE
customer_name TEXT NOT NULL
phone TEXT NOT NULL
services_json TEXT NOT NULL
total_amount INTEGER NOT NULL CHECK (total_amount >= 0)
created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
```

Поле `services_json` зберігається як JSON-масив вибраних послуг у форматі:

```json
[
  {
    "id": 1,
    "name": "покраска брів",
    "price": 350
  }
]
```

# Приклади запуска та перевірки

API запускається разом із статичним вебсервером через скрипт з `package.json`:

```powershell
npm run api
```

Команда запускає сервер:

```text
php -S localhost:8000 -t .
```

Перевірка каталогу:

```powershell
curl.exe -i -H "Origin: http://localhost:5173" http://localhost:8000/api/
```

Перевірка непідтримуваного методу:

```powershell
curl.exe -i -X PUT http://localhost:8000/api/
```
