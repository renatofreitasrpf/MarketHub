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
- `POST /api/v1/auth/register` creates a customer account and returns a Sanctum bearer token.
- `POST /api/v1/auth/login` issues a token; `GET /api/v1/auth/me` returns the authenticated profile; `POST /api/v1/auth/logout` revokes the current token.
- `PUT /api/v1/stores/{store}/employees/{user}/roles` assigns roles to an existing account when the caller has store-scoped `staff.manage`.
- `GET /api/v1/stores/{store}/categories` lists active categories with products offered by that store.
- `GET /api/v1/stores/{store}/products` lists active products and their store-specific prices.
- `GET /api/v1/stores/{store}/products/{product}` returns an active product offered by that store.

The product listing accepts `search`, `category` (category slug), and `per_page` (1–50, default 12). For local sample data, run `php artisan migrate --seed` from `apps/api`; it creates the `mercado-central` store and an example catalog. Prices are returned as decimal strings to preserve cents.

Public registration creates customers only; passwords must be at least 12 characters. Login is limited to five attempts per minute per email/IP, registration to three per minute per IP, and issued tokens expire after 30 days. Email verification and password recovery are not implemented yet.

The access-control seeder defines `administrator`, `manager`, `stockkeeper`, and `attendant` roles with composable permissions. Role grants can be scoped to a store; callers may only assign roles whose permissions they already hold, and only callers with `staff.administer` can grant the administrator role. To bootstrap the first administrator, run `php artisan db:seed` and then `php artisan markethub:admin:create` in the API directory. The command prompts for credentials and no default administrator password is stored in the repository.

Inventory balances are tracked per store offer. The transaction-safe movement service supports receipts, sales, adjustments, waste, and returns with three-decimal quantities and an append-only audit history. Manual adjustments and waste require a recorded user and reason. Inventory write endpoints are not exposed yet; protected routes will be added in the administrative inventory API milestone.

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
- `POST /api/v1/auth/register` cria uma conta de cliente e retorna um token bearer do Sanctum.
- `POST /api/v1/auth/login` emite um token; `GET /api/v1/auth/me` retorna o perfil autenticado; `POST /api/v1/auth/logout` revoga o token atual.
- `PUT /api/v1/stores/{store}/employees/{user}/roles` atribui papéis a uma conta existente quando o solicitante tem `staff.manage` naquela loja.
- `GET /api/v1/stores/{store}/categories` lista categorias ativas com produtos oferecidos pela loja.
- `GET /api/v1/stores/{store}/products` lista produtos ativos e seus preços específicos da loja.
- `GET /api/v1/stores/{store}/products/{product}` retorna um produto ativo oferecido pela loja.

A listagem aceita `search`, `category` (slug da categoria) e `per_page` (1 a 50, padrão 12). Para criar dados de exemplo, execute `php artisan migrate --seed` em `apps/api`; o comando cria a loja `mercado-central` e um catálogo de exemplo. Os preços são retornados como strings decimais para preservar os centavos.

O cadastro público cria somente contas de clientes; a senha deve ter ao menos 12 caracteres. O login é limitado a cinco tentativas por minuto por email/IP, o cadastro a três por minuto por IP e os tokens expiram após 30 dias. Verificação de email e recuperação de senha ainda não foram implementadas.

O seeder de controle de acesso define os papéis `administrator`, `manager`, `stockkeeper` e `attendant` com permissões combináveis. As atribuições podem ser limitadas a uma loja; o solicitante só pode conceder papéis cujas permissões já possui, e somente quem tem `staff.administer` pode conceder o papel de administrador. Para criar o primeiro administrador, execute `php artisan db:seed` e depois `php artisan markethub:admin:create` na pasta da API. O comando solicita as credenciais e nenhuma senha padrão de administrador fica no repositório.

O saldo de estoque é controlado por oferta da loja. O serviço transacional de movimentações suporta recebimentos, vendas, ajustes, perdas e devoluções, com quantidades de três casas decimais e histórico somente de acréscimo. Ajustes e perdas manuais exigem usuário responsável e justificativa. Endpoints de escrita do estoque ainda não foram expostos; rotas protegidas serão adicionadas na etapa da API administrativa de estoque.
