# BOTC Web App

Проект для онлайн-игры в стиле Blood on the Clocktower:
- `frontend` - Vue 3 (Vite, Pinia, Vue Router, Axios, SCSS)
- `backend` - Laravel API
- `postgres` - PostgreSQL

В production доступ:
- Приложение: `http://localhost`
- API: `http://localhost/api`
- Проверка API: `http://localhost/api/ping`

## Запуск в Dev

Запуск:

```bash
docker compose up -d --build
```

Остановка:

```bash
docker compose down
```

Проверка статуса:

```bash
docker compose ps
```

## Запуск в Prod

Запуск:

```bash
docker compose -f docker-compose.prod.yml up -d --build
```

Остановка:

```bash
docker compose -f docker-compose.prod.yml down
```

Проверка статуса:

```bash
docker compose -f docker-compose.prod.yml ps
```

## Важно

Не запускай `dev` и `prod` одновременно: они используют одинаковые порты (`80`, `5432`).
Перед переключением режима сначала останови текущий стек командой `down`.
