# Frontend SPA

Vue 3 application with:

- Vue Router
- Pinia store
- Axios HTTP client

## Run

```bash
npm install
npm run dev
```

## Docker

From project root:

```bash
docker compose up --build
```

Frontend runs on `http://localhost`.

## Production Docker

From project root:

```bash
docker compose -f docker-compose.prod.yml up -d --build
```

Production frontend runs on `http://localhost` and proxies API requests to `http://localhost/api`.

## API Base URL

Create `.env` from `.env.example` or set:

```bash
VITE_API_BASE_URL=/api
```

## Test Route

Open `http://localhost:5173/api-check` to call backend endpoint `GET /api/ping`.
