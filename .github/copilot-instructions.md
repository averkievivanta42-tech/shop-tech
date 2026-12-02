# Інструкції для Copilot

Дотримуйся правил із `AGENTS.md` та контракту `docs/API.md`:
- PHP 8.2+, `declare(strict_types=1);`, без сторонніх фреймворків.
- SQL тільки в `backend/src/Repository/` через `prepare()` + `execute()`.
- `echo` і `header()` тільки в `backend/src/Http/Response.php`.
- Суму замовлення рахувати лише за цінами з БД у транзакції (`orders` + `order_items`).
- При 500 не віддавати текст винятку клієнту.
- Після змін перевіряти `php backend/tests/smoke.php` і `npm run build`.
