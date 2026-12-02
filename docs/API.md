# Контракт API - МегаТренд

Базова адреса: `http://127.0.0.1:8000`
Формат усіх відповідей: `application/json; charset=utf-8`.

## Маршрути

| Метод | Шлях | Успіх | Помилки |
| --- | --- | --- | --- |
| `GET` | `/` | `200` - статус сервісу і лічильники БД | `500` |
| `GET` | `/api/products` | `200` - масив товарів | `500` |
| `GET` | `/api/products/{id}` | `200` - об'єкт товару | `404` |
| `GET` | `/api/products/{id}/related` | `200` - масив до 4 схожих товарів тієї ж категорії | `404` |
| `GET` | `/api/orders` | `200` - масив замовлень | `500` |
| `POST` | `/api/orders` | `201` - `{ id, orderNumber, subtotal, discount, total }` | `400`, `422` |
| `POST` | `/api/reviews` | `201` - `{ review, rating, reviewsCount }` | `400`, `404`, `422` |
| `OPTIONS` | будь-який маршрут | `204` + CORS-заголовки | - |

Для непідтримуваних HTTP-методів на існуючому маршруті повертається `405` із заголовком `Allow` та JSON `{"error": "Метод не дозволено"}`.

## Деталі запитів

### `GET /api/products`

Підтримує query-параметри:
- `category` - точна назва категорії (наприклад `?category=Ноутбуки`)
- `brand` - бренд (наприклад `?brand=Apple`)
- `inStock=1` - лише товари в наявності
- `search` - пошук по назві, бренду, артикулу та опису

Приклад елемента масиву (`200 OK`):
```json
{
  "id": 1,
  "sku": "MT-10421",
  "brand": "Apple",
  "name": "Apple MacBook Air 13.6\" M2 256GB Midnight (MLY33)",
  "category": "Ноутбуки",
  "price": 43999,
  "oldPrice": 47999,
  "image": "images/products/p01-1.jpg",
  "images": ["images/products/p01-1.jpg", "images/products/p01-2.jpg"],
  "badge": "Хіт продажів",
  "inStock": true,
  "warranty": "12 місяців офіційної гарантії",
  "fullDescription": "...",
  "specs": {},
  "rating": 5,
  "reviewsCount": 1,
  "reviews": [],
  "filterAttributes": {}
}
```

### `GET /api/products/{id}`

- `200` - об'єкт товару.
- `404` - `{"error": "Товар не знайдено"}`.

### `GET /api/products/{id}/related`

Повертає до `limit` (за замовчуванням 4, максимум 8) товарів тієї ж категорії без самого товару.
- `404` - `{"error": "Товар не знайдено"}`.

### `POST /api/orders`

Тіло запиту:
```json
{
  "customer": {
    "fullName": "Іваненко Іван",
    "phone": "+380671234567",
    "email": "ivan@example.com",
    "city": "Київ",
    "deliveryMethod": "nova-branch",
    "deliveryAddress": "Відділення 12",
    "paymentMethod": "cod",
    "comment": ""
  },
  "items": [
    { "id": 1, "quantity": 2 }
  ],
  "promoCode": "KPI10"
}
```

Ціни товарів та підсумкова сума завжди обчислюються на сервері з БД (ціна з клієнта ігнорується). Збереження в `orders` і `order_items` виконується в транзакції.

Відповідь `201 Created`:
```json
{
  "id": 1,
  "orderNumber": "MT-48219",
  "subtotal": 87998,
  "discount": 8800,
  "total": 79198
}
```

Помилка валідації `422`:
```json
{
  "errors": {
    "customer": "Вкажіть ім'я",
    "phone": "Формат: +380ххххххххх",
    "items": "Кошик порожній"
  }
}
```

### `POST /api/reviews`

Тіло запиту:
```json
{
  "productId": 1,
  "author": "Олена",
  "rating": 5,
  "text": "Все сподобалось"
}
```

Відповідь `201 Created`:
```json
{
  "review": {
    "id": 112,
    "author": "Олена",
    "rating": 5,
    "date": "02.12.2026",
    "text": "Все сподобалось"
  },
  "rating": 5,
  "reviewsCount": 2
}
```

## Помилки сервера

При непередбаченій помилці повертається `500` із `{"error": "Внутрішня помилка сервера"}` без деталей винятку.
