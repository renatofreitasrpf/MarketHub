# MarketHub

MarketHub is a hybrid supermarket platform for online shopping and in-store sales, with a shared catalog, inventory, and operations.

AI is used as a supporting tool for planning, implementation, documentation, review, and testing. Technical decisions, validation, and responsibility for the code remain with the author.

[Open the live demo](https://renatofreitasrpf.github.io/MarketHub/).

The first release targets one store while keeping the domain ready to support more. Delivery will be incremental: catalog and inventory first, then online orders, followed by a full point of sale and operational reporting.

## Planned stack

- **Web:** React, TypeScript, and Tailwind CSS
- **API:** PHP and Laravel, with Laravel Sanctum for authentication
- **Data:** MySQL
- **Quality:** Pest or PHPUnit for the API, frontend tests, and GitHub Actions
- **Local development:** Docker
- **Hosting:** static frontend on GitHub Pages; API and database hosted separately

## Project plan

See [docs/PLANO_DO_PROJETO.md](docs/PLANO_DO_PROJETO.md) for product scope, architecture principles, milestones, and quality goals.

## Local development

```powershell
cd apps/web
npm install
if (-not (Test-Path .env.local)) { Copy-Item .env.example .env.local }
npm run dev
```

In another terminal, start the API:

```powershell
cd apps/api
composer install
if (-not (Test-Path .env)) { Copy-Item .env.example .env }
if (-not (Test-Path database/database.sqlite)) { New-Item -ItemType File database/database.sqlite | Out-Null }
php artisan key:generate
php artisan migrate
php artisan serve
```

To validate, run `npm test`, `npm run lint`, and `npm run build` from `apps/web`; run `php artisan test` from `apps/api`.

The storefront and store dashboard use the API URL in `VITE_API_BASE_URL`. Customers can register or sign in, choose delivery or pickup, and place orders; the API validates stock and calculates prices and totals. Payment is simulated and no real charges are made. For GitHub Pages, configure the repository variables `VITE_API_BASE_URL` and `VITE_STORE_SLUG`; on the API, include the site origin in `FRONTEND_ORIGINS`. Tokens stay in browser memory only.

## Status

The storefront uses the API catalog; simulated online checkout, customer order history, and the store order queue are available. Staff can filter orders by status, review items and status history, and request transitions allowed by the API; the order queue is separate from the reports dashboard. The backend remains the source of truth for authorization and transitions. It currently uses SQLite locally; MySQL/Docker is not configured yet.

[Leia em português](README.md).
