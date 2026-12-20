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
- `GET /api/v1/stores/{store}/categories` lists active categories with products offered by that store.
- `GET /api/v1/stores/{store}/products` lists active products and their store-specific prices.
- `GET /api/v1/stores/{store}/products/{product}` returns an active product offered by that store.

The product listing accepts `search`, `category` (category slug), and `per_page` (1–50, default 12). For local sample data, run `php artisan migrate --seed` from `apps/api`; it creates the `mercado-central` store and an example catalog. Prices are returned as decimal strings to preserve cents.

Inventory balances are tracked per store offer. The transaction-safe movement service supports receipts, sales, adjustments, waste, and returns with three-decimal quantities and an append-only audit history. Manual adjustments and waste require a recorded user and reason. Inventory write endpoints are intentionally not exposed until employee authentication and permissions are implemented.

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
- `GET /api/v1/stores/{store}/categories` lista categorias ativas com produtos oferecidos pela loja.
- `GET /api/v1/stores/{store}/products` lista produtos ativos e seus preços específicos da loja.
- `GET /api/v1/stores/{store}/products/{product}` retorna um produto ativo oferecido pela loja.

A listagem aceita `search`, `category` (slug da categoria) e `per_page` (1 a 50, padrão 12). Para criar dados de exemplo, execute `php artisan migrate --seed` em `apps/api`; o comando cria a loja `mercado-central` e um catálogo de exemplo. Os preços são retornados como strings decimais para preservar os centavos.

O saldo de estoque é controlado por oferta da loja. O serviço transacional de movimentações suporta recebimentos, vendas, ajustes, perdas e devoluções, com quantidades de três casas decimais e histórico somente de acréscimo. Ajustes e perdas manuais exigem usuário responsável e justificativa. Endpoints de escrita do estoque só serão expostos após a implementação da autenticação e das permissões de funcionários.
