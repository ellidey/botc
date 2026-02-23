# BOTC Web App

Проект для онлайн-игры в стиле Blood on the Clocktower:
- `frontend` - Vue 3 (Vite, Pinia, Vue Router, Axios, SCSS)
- `backend` - Laravel REST API + Sanctum + Reverb (WebSocket)
- `postgres` - PostgreSQL

## Точки доступа
- Приложение: `http://localhost`
- API: `http://localhost/api`
- Проверка API: `http://localhost/api/ping`
- WebSocket (Reverb): `ws://localhost:8080`

## Запуск в Dev
Запуск:

```bash
docker compose up -d --build
```

Остановка:

```bash
docker compose down
```

Статус:

```bash
docker compose ps
```

Логи Reverb:

```bash
docker compose logs -f backend_reverb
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

Статус:

```bash
docker compose -f docker-compose.prod.yml ps
```

Логи Reverb:

```bash
docker compose -f docker-compose.prod.yml logs -f backend_reverb
```

## Полезные команды
Перезапуск только realtime-сервиса:

```bash
docker compose restart backend_reverb
```

```bash
docker compose -f docker-compose.prod.yml restart backend_reverb
```

## Важно
- Не запускай `dev` и `prod` одновременно: они используют одинаковые порты (`80`, `8080`, `5432/5433`).
- Перед переключением режима останови текущий стек командой `down`.
