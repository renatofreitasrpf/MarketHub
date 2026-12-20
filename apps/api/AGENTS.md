# MarketHub API contributor guidance

- Keep API code in `apps/api`; the React application is in `apps/web`.
- Follow Laravel conventions and keep controllers, requests, policies, and domain services focused.
- Add feature tests for externally visible API behavior and run `php artisan test`.
- Run `vendor/bin/pint --test` before submitting PHP changes.
- Keep secrets in `.env`, never in tracked files; update `.env.example` when configuration changes.
- Treat product prices and inventory as server-owned data. Use transactions for order and stock changes.
