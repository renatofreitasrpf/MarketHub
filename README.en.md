# MarketHub

MarketHub is a hybrid supermarket platform for online shopping and in-store sales, with a shared catalog, inventory, and operations.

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
npm run dev
```

To validate the frontend, run `npm test`, `npm run lint`, and `npm run build` from `apps/web`.

## Status

Project foundations are defined. The catalog prototype is underway; the Laravel API has not been started yet.

[Leia em português](README.md).
