# Backend API

Laravel 12 backend configured as API-only service for the Vue frontend.

## Run

```bash
composer install
php artisan key:generate
php artisan migrate
php artisan serve
```

## Docker

From project root:

```bash
docker compose up --build
```

Backend API is reachable through frontend proxy at `http://localhost/api`, and PostgreSQL at `localhost:5433`.

After the backend finishes starting, seed local demo accounts and rooms:

```bash
docker compose exec backend php artisan db:seed
```

Sign in with `test@example.com` / `password`. See the root README for all demo accounts.

## Production Docker

From project root:

```bash
docker compose -f docker-compose.prod.yml up -d --build
```

Production endpoint: `GET http://localhost/api/ping`.

## Test Endpoint

`GET /api/ping`

Example response:

```json
{
  "status": "ok",
  "message": "Laravel API is reachable",
  "timestamp": "2026-02-11T00:00:00+00:00"
}
```

## CORS

Allowed origin is configured via `FRONTEND_URL` in `.env` (default: `http://localhost`).
