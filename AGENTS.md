# Правила проєкту - API каталогу

## Стек
- Backend: PHP 8.2+, без фреймворків, автозавантаження PSR-4 (`App\` -> `backend/src/`).
- БД: PDO (SQLite за замовчуванням у `backend/var/catalog.sqlite`, MySQL через `DB_DSN`, `DB_USER`, `DB_PASS`).
- Frontend: Vue 3 (`<script setup>`) + Vite.

## Розподіл шарів у `backend/`
- `public/index.php` - ініціалізація, маршрути, перехоплення винятків.
- `src/Http/` - `Request`, `Response`, `Router`.
- `src/Controller/` - читання запиту, валідація, повернення `Response`. Без SQL.
- `src/Repository/` - увесь SQL тільки тут. Про HTTP нічого не знає.

## Заборонено
- Склеювати SQL із даними користувача: лише `prepare()` + `execute()`.
- Викликати `echo` або `header()` поза `App\Http\Response`.
- Віддавати клієнту текст винятку або стек при `500`.
- Довіряти ціні та сумі з кошика при створенні замовлення - завжди брати ціну з БД.
- Зберігати паролі БД чи `.env` у репозиторії.

## Перевірка готовності
- `php backend/tests/smoke.php` (або `composer test` у `backend/`) - усі перевірки проходять.
- `npm run build` збирається без помилок.
- Кожен новий ендпоінт описаний у `docs/API.md` і покритий тестом у `backend/tests/smoke.php`.
