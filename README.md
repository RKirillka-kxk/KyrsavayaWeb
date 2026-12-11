# Учебный стенд PHP + React (офлайн)

**PHP 8.3 + Apache**, **Node 20 + Vite + React**. Интернет не нужен: образ загружается из файла `mivlgu-webdev.tar`.

Нужны только **Docker Desktop** (Windows/macOS) или **Docker Engine** (Linux).

## Что получится после запуска

| Адрес | Что это |
|---|---|
| http://localhost:5173 | React (правки в `frontend/` видны сразу) |
| http://localhost:8080 | PHP (файлы в `backend/`) |
| http://localhost:8080/db.php | Клиент базы (как phpMyAdmin) |
| http://localhost:5173 → `/api/...` | Запросы из React проксируются в PHP |

База учебного примера — **SQLite**, отдельный контейнер MySQL не нужен.

## База данных

Это не MySQL: сервера, логина и пароля к СУБД нет. База — файл `backend/data/app.db`.

Все параметры в **`backend/config.php`**.

| Что | Значение |
|---|---|
| Тип | SQLite |
| Файл | `backend/data/app.db` |
| Клиент | http://localhost:8080/db.php |

phpMyAdmin сюда не подойдёт (он умеет только MySQL/MariaDB). В стенде свой клиент: таблицы слева, SQL справа.

## Запуск

1. Установите и **запустите** Docker.
2. Скопируйте папку проекта и `mivlgu-webdev.tar` на диск.
3. В корне проекта:

**macOS / Linux**

```bash
./scripts/load-image.sh mivlgu-webdev.tar
docker compose up
```

**Windows PowerShell**

```powershell
.\scripts\load-image.ps1 mivlgu-webdev.tar
docker compose up
```

Или вручную:

```bash
docker load -i mivlgu-webdev.tar
docker compose up
```

Остановка: `Ctrl+C`, затем при необходимости `docker compose down`.

Не запускайте `docker compose build` — образ уже готов, сборка требует интернет.

## Как править код

| Папка | Назначение |
|---|---|
| `frontend/` | React (Vite). Сохранили файл — страница обновится сама. |
| `backend/` | PHP. Обновите вкладку в браузере. |
| `backend/api/ping.php` | Проверка, что API живо. |
| `backend/api/notes.php` | Учебный CRUD на SQLite. |

`node_modules` ставить не нужно: они уже внутри образа. Новые npm/composer-пакеты без интернета поставить нельзя — работайте с тем, что есть (`react`, `react-router-dom`, `axios`, Composer).

## Полезные команды

```bash
docker compose ps
docker compose logs -f
docker compose exec web bash
docker compose exec web php -v
docker compose exec web node -v
```

Зайти в контейнер и выполнить PHP-файл:

```bash
docker compose exec web php /var/www/html/api/ping.php
```

## Частые проблемы

**`docker load` не находится / Docker daemon is not running**  
Docker установлен, но не запущен. Откройте Docker Desktop и дождитесь зелёного статуса.

**`pull access denied` или попытка скачать образ**  
Образ не загружен из `.tar`, либо команда выполнена не из этой папки. Сначала `docker load`, потом `docker compose up`.

**Порты 5173 или 8080 заняты**  
Закройте старый контейнер (`docker compose down`) или другую программу на этих портах.

**На Windows файлы не обновляются в браузере**  
В Vite включён `usePolling`. Если всё равно нет обновления — сохраните файл ещё раз и обновите страницу.

**Apple Silicon (Mac M1/M2/M3)**  
Образ amd64 запускается через эмуляцию Docker Desktop — это ожидаемо.
