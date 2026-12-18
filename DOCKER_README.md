# Запуск проекта через Docker

## Что требуется
- Docker Desktop или Docker Engine
- Docker Compose v2

## Локальный запуск
1. Скопируйте `.env.example` в `.env`.
2. Замените значения `DB_PASS` и `MYSQL_ROOT_PASSWORD` на длинные уникальные пароли.
3. В корне проекта выполните:

   ```bash
   docker compose up --build -d
   ```

4. Откройте http://localhost:8080

При первом запуске MySQL создаст базу и выполнит `public/install.sql`.
Данные БД сохраняются в Docker volume `mysql_data`.

## Остановка
```bash
docker compose down
```

Чтобы удалить также сохранённую базу данных:
```bash
docker compose down -v
```

## GitHub
Добавьте в репозиторий `Dockerfile`, `.dockerignore`, `docker-compose.yml`,
`.env.example` и папку `public/`. Файл `.env` с реальными паролями
не добавляйте в GitHub.

## Важно перед публикацией
- Замените тестовый пароль администратора и проверьте способ его хранения.
- Не используйте демонстрационные пароли из `.env.example` в production.
- Настройте HTTPS на хостинге или через reverse proxy.
- SQL-скрипт в `/docker-entrypoint-initdb.d` выполняется только при первом
  создании пустого тома MySQL. При изменении схемы существующую БД нужно
  обновлять отдельно.
- В `config.php` параметры подключения берутся из переменных окружения.
