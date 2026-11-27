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

In Docker, open `http://localhost/api-check` to call backend endpoint `GET /api/ping`.

## Role images

The three bundled Russian scripts use local role images, resolved in `src/lib/roleImages.js`,
so the role picker and table do not depend on Bloodstar availability.
Trouble Brewing images are in `src/assets/image/Trouble Brewing`.
Bad Moon Rising and Sects & Violets images in `src/assets/image/roles` were sourced from
[Townsquare](https://github.com/bra1n/townsquare/tree/develop/src/assets/icons).
Custom image URLs in other scripts are preserved.
