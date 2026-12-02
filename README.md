# МегаТренд - інтернет-магазин техніки

Вебпроєкт інтернет-магазину електроніки: фронтенд на **Vue 3 + Vite**, бекенд API на **PHP 8** з базою даних **SQLite (PDO)**.

## Що реалізовано

- **Каталог (38 товарів):** категорії, фільтрація за ціною, брендами, наявністю й характеристиками, сортування та пошук. Усі фото товарів збережені локально в `public/images/products/`.
- **Сторінка товару:** галерея фото, таблиця характеристик, відгуки покупців (зберігаються в БД) та схожі товари.
- **Кошик і замовлення:** зміна кількості, `localStorage`, промокоди (`2027`, `STUDENT10`, `KPI10`, `VUE20`, `PROMO500`), оформлення замовлення з перевіркою форми та розрахунком суми на сервері за цінами з БД у транзакції.
- **Бекенд на PHP + PDO:** шарова структура (`Router -> Controller -> Repository -> Response`), підготовлені запити (`prepare()` + `execute()`), SQLite за замовчуванням (`backend/var/catalog.sqlite`) з можливістю перемкнутися на MySQL через `DB_DSN`.

## API

Детальний контракт описано в [docs/API.md](docs/API.md). Основні маршрути:

- `GET /` - статус API та кількість записів у БД
- `GET /api/products` - каталог товарів (`?category=`, `?brand=`, `?inStock=1`, `?search=`)
- `GET /api/products/{id}` - один товар за ID
- `GET /api/products/{id}/related` - схожі товари тієї ж категорії
- `GET /api/orders`, `POST /api/orders` - перегляд та створення замовлення
- `POST /api/reviews` - додавання відгуку до товару

## Запуск локально

Потрібні **Node.js** та **PHP 8.2+** (з розширенням `pdo_sqlite`).

1. Встановити залежності фронтенду:
```bash
npm install
```

2. Запустити PHP-бекенд (перший термінал):
```bash
npm run backend
# або: php -S 127.0.0.1:8000 -t backend/public
```

3. Запустити Vue-фронтенд (другий термінал):
```bash
npm run dev
```

Сайт відкривається на `http://localhost:5173/`, API - на `http://127.0.0.1:8000/api/products`.

## Тести та БД

Перевірка контракту API (автотести):
```bash
npm run test:api
# або: php backend/tests/smoke.php (чи composer test у папці backend/)
```

Перестворити та заповнити БД з нуля:
```bash
npm run seed
# або: php backend/bin/init-db.php
```

Збірка фронтенду:
```bash
npm run build
```

## Структура проєкту

```text
├── backend/
│   ├── bin/init-db.php
│   ├── db/schema.sql
│   ├── public/index.php
│   ├── src/
│   │   ├── Controller/
│   │   ├── Http/
│   │   ├── Repository/
│   │   └── Database.php
│   ├── tests/smoke.php
│   ├── var/catalog.sqlite
│   ├── bootstrap.php
│   ├── composer.json
│   └── config.php
├── docs/API.md
├── public/
│   ├── images/products/
│   ├── posters/
│   └── products.json
├── src/
├── AGENTS.md
├── package.json
└── vite.config.js
```
