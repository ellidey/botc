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

После первого запуска заполнить локальную базу демоданными:

```bash
docker compose exec backend php artisan db:seed
```

Миграции выполняются при старте backend и добавляют 3 сценария, путешественников и легенды.
Сидер добавляет 3 публичные комнаты и 10 аккаунтов. Повторный запуск не создаёт дубликатов
и не сбрасывает текущие игры. Демоданные доступны только при `APP_ENV=local`.

- Рассказчик в `demo-trouble-brewing`: `test@example.com` / `password`.
- Игроки за этим столом: `player1@example.com` … `player7@example.com` / `password`.
- Рассказчики остальных комнат: `storyteller2@example.com`, `storyteller3@example.com` / `password`.

Данные PostgreSQL сохраняются в Docker volume при обычной остановке через `down`.
Подключение к БД с хоста: `localhost:5433`, база/пользователь/пароль: `botc`.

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

### Голос и камеры за игровым столом

Локальный `docker compose up -d` запускает LiveKit вместе с приложением. Откройте сайт через
`http://localhost`. Для проверки используйте разные аккаунты в двух профилях браузера.
При входе участники автоматически слышат общий стол. Чтобы говорить, включите микрофон.
Во вкладке «Голос» можно перейти в отдельный канал и вернуться за общий стол.
Камеры включаются отдельно. Смена голосового канала сохраняет трансляцию видео на столе.

Для опубликованного сайта предоставьте Laravel настройки своего LiveKit через
`backend/.env.production`:

| Переменная | Значение |
| --- | --- |
| `LIVEKIT_URL` | Публичный адрес сигнализации, например `wss://media.example.org` |
| `LIVEKIT_SERVER_URL` | HTTP(S)-адрес RoomService, доступный из контейнера Laravel |
| `LIVEKIT_API_KEY` | Ключ API с этого сервера |
| `LIVEKIT_API_SECRET` | Секрет этого ключа |

Локальный конфиг объявляет loopback-адрес для ICE. Для игры с разных устройств
нужны HTTPS для сайта, доверенный сертификат для WSS, доступный клиентам адрес ICE
и открытые RTC-порты. Для сетей, блокирующих прямое соединение, настройте TURN/TLS.
[Развёртывание LiveKit](https://docs.livekit.io/transport/self-hosting/deployment/)
