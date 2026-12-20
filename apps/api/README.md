# MarketHub API

[Leia em português](#português).

Laravel API for MarketHub. The React storefront lives separately in `apps/web`.

## Local development

From `apps/api`, run:

```powershell
composer install
if (-not (Test-Path .env)) { Copy-Item .env.example .env }
if (-not (Test-Path database/database.sqlite)) { New-Item -ItemType File database/database.sqlite | Out-Null }
php artisan key:generate
php artisan migrate
php artisan serve
```

Run the API test suite with `php artisan test`. The current development setup uses SQLite; MySQL remains the target database for the full local Docker environment and deployment.

## API

- `GET /api/health` returns the API health status.
- Sanctum is installed for the customer and employee authentication milestone.

## Português

API Laravel do MarketHub. A loja React fica separada em `apps/web`.

### Desenvolvimento local

Na pasta `apps/api`, execute:

```powershell
composer install
if (-not (Test-Path .env)) { Copy-Item .env.example .env }
if (-not (Test-Path database/database.sqlite)) { New-Item -ItemType File database/database.sqlite | Out-Null }
php artisan key:generate
php artisan migrate
php artisan serve
```

Execute os testes com `php artisan test`. O ambiente local atual usa SQLite; MySQL continua sendo o banco alvo para o ambiente Docker completo e a publicação.

### API

- `GET /api/health` retorna o estado de saúde da API.
- Sanctum está instalado para a etapa de autenticação de clientes e funcionários.
