# MarketHub

[![API tests](https://github.com/renatofreitasrpf/MarketHub/actions/workflows/api-tests.yml/badge.svg?branch=main)](https://github.com/renatofreitasrpf/MarketHub/actions/workflows/api-tests.yml)
[![Deploy to GitHub Pages](https://github.com/renatofreitasrpf/MarketHub/actions/workflows/deploy.yml/badge.svg?branch=main)](https://github.com/renatofreitasrpf/MarketHub/actions/workflows/deploy.yml)

MarketHub is a hybrid supermarket platform for online shopping and in-store sales, with a shared catalog, inventory, and operations.

AI is used as a supporting tool for planning, implementation, documentation, review, and testing. Technical decisions, validation, and responsibility for the code remain with the author.

[Open the live demo](https://renatofreitasrpf.github.io/MarketHub/).

![MarketHub preview: a digital storefront for supermarket shopping](apps/web/public/markethub-social.png)

[LinkedIn launch article (Portuguese draft)](docs/ARTIGO_LINKEDIN.md).

The demo covers one store at a time and brings together catalog, inventory, online shopping, order operations, point of sale, and reporting through incremental deliveries.

## Technology stack

- **Web:** React, TypeScript, and Tailwind CSS
- **API:** PHP and Laravel, with Laravel Sanctum for authentication
- **Data:** PostgreSQL on Neon for hosting; SQLite for local development
- **Quality:** PHPUnit for the API, frontend tests, lint/build, and GitHub Actions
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

The storefront and store dashboard use the API URL in `VITE_API_BASE_URL`. Customers can register or sign in, choose delivery or pickup, and place orders; the API validates stock and calculates prices and totals. For delivery, checkout can use the saved default address or let the customer enter another address. Checkout demonstrates the `MARKETHUB10` percentage coupon, with a 10% discount and a R$ 50.00 minimum subtotal. Authenticated customers can also update their name and manage a private list of delivery addresses. Payment is simulated and no real charges are made. For GitHub Pages, configure the repository variables `VITE_API_BASE_URL` and `VITE_STORE_SLUG`; on the API, include the site origin in `FRONTEND_ORIGINS`. Tokens stay in browser memory only. Password recovery uses one-time email links; enable it on Render by configuring `FRONTEND_URL` and a real SMTP provider.

## What works today

The storefront uses the API catalog. Simulated checkout supports delivery or pickup, saved or manual addresses, the `MARKETHUB10` demo coupon, and customer order history. Email password recovery requires a real SMTP provider; the backend blocks log mailers in production to prevent reset links from leaking. Staff can operate the order queue and its transitions, record stock movements, use the POS, and view store-scoped reports. The API is the source of truth for authorization, prices, inventory, and operational rules. Local development uses SQLite; the hosted demo uses Render + Neon, and the frontend is published on GitHub Pages.

## Deploy the API (Render + Neon)

The root `render.yaml` configures the Laravel API as a Docker web service on
Render's Free plan, using an external PostgreSQL database, a health check, and
migrations at startup. The container uses Render's `PORT`, sends logs to
`stderr`, and does not rely on persistent local files.

1. Treat this free environment as a demo/staging environment, not production:
   use fictional data only and do not store real customer data.
2. Create a Neon Free PostgreSQL project, preferably in the same region as the
   Render service, and copy its connection string with `sslmode=require`.
3. In Render, create a Blueprint connected to this repository and select
   `render.yaml`. Enter the Neon connection string as the secret `DB_URL` and
   provide the `MARKETHUB_BOOTSTRAP_ADMIN_NAME`,
   `MARKETHUB_BOOTSTRAP_ADMIN_EMAIL`, and `MARKETHUB_BOOTSTRAP_ADMIN_PASSWORD`
   secrets. Generate a Laravel-compatible `APP_KEY` by running
   `php artisan key:generate --show` from `apps/api` and enter it as the
   corresponding secret. Never commit these values.
4. The first deploy runs migrations and an initial hook that seeds demo catalog/
   permissions and creates the administrator. After the hook succeeds, remove
   all three bootstrap variables from Render. If an existing store returns a
   missing-store error from the catalog, set `MARKETHUB_SEED_CATALOG=true` in
   Render's environment and deploy. The entrypoint then runs only the idempotent
   catalog seeder after migrations; verify
   `/api/v1/stores/mercado-central/products`, then set the variable to `false`
   (or remove it) and deploy again. This mode does not create permissions, an
   administrator, or inventory. The initial seeder does not create inventory:
   record stock through the authorized UI. The Free plan has no Shell access.
   If no administrator can access the store panel, set a name, a new unused
   email, and a password of at least 12 characters in Render's
   `MARKETHUB_BOOTSTRAP_ADMIN_*` variables; set
   `MARKETHUB_BOOTSTRAP_ADMIN_ON_START=true` and deploy. After confirming the
   account can access the panel, set the flag to `false` (or remove it) and
   remove the three bootstrap variables.
5. After deployment, check `https://<service>.onrender.com/api/health` and set
   `APP_URL` to the actual HTTPS URL.
6. To enable password recovery, set `FRONTEND_URL` to
   `https://renatofreitasrpf.github.io/MarketHub/` and configure a real SMTP
   provider in Render with `MAIL_MAILER=smtp`, `MAIL_HOST`, `MAIL_PORT`,
   `MAIL_SCHEME`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_FROM_ADDRESS`, and
   `MAIL_FROM_NAME`. Keep `MAIL_PASSWORD` secret and do not use `log` or `array`
   in production; the API blocks those mailers so reset links are not written to
   logs. Reset links expire after 60 minutes.
7. Set the GitHub Actions variables `VITE_API_BASE_URL` to
   `https://<service>.onrender.com/api/v1` and `VITE_STORE_SLUG` to
   `mercado-central`, then validate CORS, the catalog, and authenticated flows.

Free services can suspend or reduce availability: Render spins down after
15 minutes without traffic and Neon scales the database to zero after
inactivity. The first request may be slow; the free plan is not production
hosting with guaranteed availability.

[Leia em português](README.md).
