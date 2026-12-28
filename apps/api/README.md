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

Run the API test suite with `php artisan test`. The current development setup uses SQLite; PostgreSQL is used by the API CI workflow and the hosted Render + Neon demo. CORS allows the frontend origins listed in `FRONTEND_ORIGINS`, defaulting to `http://localhost:5173` for local development; set the exact deployed frontend origin on the API host.

## API

- `GET /api/health` returns the API health status.
- `POST /api/v1/auth/register` creates a customer account and returns a Sanctum bearer token.
- `POST /api/v1/auth/login` issues a token; `GET /api/v1/auth/me` returns the authenticated profile; `POST /api/v1/auth/logout` revokes the current token.
- `GET|POST /api/v1/auth/addresses` lists or creates the authenticated customer's private delivery addresses; `PATCH /api/v1/auth/addresses/{address}` partially updates one; `DELETE /api/v1/auth/addresses/{address}` deactivates it.
- `POST /api/v1/auth/forgot-password` sends a time-limited reset link when the email is registered; `POST /api/v1/auth/reset-password` validates the token and sets a new password.
- `PUT /api/v1/stores/{store}/employees/{user}/roles` assigns roles to an existing account when the caller has store-scoped `staff.manage`.
- `GET /api/v1/stores/{store}/categories` lists active categories with products offered by that store.
- `GET /api/v1/stores/{store}/products` lists active products and their store-specific prices.
- `GET /api/v1/stores/{store}/products/{product}` returns an active product offered by that store.
- `GET|POST /api/v1/admin/categories` lists or creates shared categories; `PATCH /api/v1/admin/categories/{category}` updates one. These routes require a global `catalog.manage` grant.
- `GET|POST /api/v1/admin/products` lists or creates shared product records; `PATCH /api/v1/admin/products/{product}` updates one. These routes require a global `catalog.manage` grant.
- `GET|POST /api/v1/stores/{store}/catalog/offers` lists or adds products to a store; `PATCH /api/v1/stores/{store}/catalog/offers/{offer}` changes only that store's price or availability. These routes require store-scoped `catalog.manage`.
- `GET /api/v1/stores/{store}/inventory` lists store-scoped stock balances; requires `inventory.view`.
- `GET /api/v1/stores/{store}/inventory/movements` lists the append-only movement history; requires `inventory.view`.
- `POST /api/v1/stores/{store}/inventory/{storeProduct}/movements` records a stock movement; requires `inventory.manage`.
- `PATCH /api/v1/stores/{store}/inventory/{storeProduct}/threshold` updates the low-stock threshold; requires `inventory.manage`.
- `POST /api/v1/stores/{store}/orders` creates an authenticated customer's online order. The optional UUID `Idempotency-Key` header replays the original order for the same key and payload; reusing the key with a different payload returns `409`.
- `GET /api/v1/orders` lists the authenticated customer's order history; `GET /api/v1/orders/{order}` returns only that customer's order.
- `GET /api/v1/stores/{store}/orders` lists store orders; `GET /api/v1/stores/{store}/orders/{order}` returns a store-scoped order. Both require `orders.view`.
- `PATCH /api/v1/stores/{store}/orders/{order}/status` advances or cancels an order; requires `orders.manage`.
- `GET /api/v1/stores/{store}/cash-register-shifts/current`, `POST /api/v1/stores/{store}/cash-register-shifts`, and `POST /api/v1/stores/{store}/cash-register-shifts/{shift}/close` manage the authenticated cashier's shift; require `pos.operate`.
- `GET|POST /api/v1/stores/{store}/cash-register-shifts/{shift}/movements` lists or records cash-in/cash-out movements; requires `pos.operate`.
- `POST /api/v1/stores/{store}/pos/sales` records an in-person sale; requires `pos.operate`. The optional UUID `Idempotency-Key` header uses the same replay/conflict behavior as online orders.
- `GET /api/v1/stores/{store}/reports/sales`, `/top-products`, and `/inventory` provide store-scoped operational reports; require `reports.view`.
- `GET /api/v1/stores/{store}/activity` lists the store-scoped employee activity log; requires `reports.view`.

The product listing accepts `search`, `category` (category slug), and `per_page` (1–50, default 12). For local sample data, run `php artisan migrate --seed` from `apps/api`; it creates the `mercado-central` store and an example catalog. Prices are returned as decimal strings to preserve cents.

The inventory listing accepts `search`, `low_stock`, and `per_page` (1–50, default 20). Movement history accepts `store_product_id`, `type`, and `per_page` (1–50, default 20). Movement requests provide `type`, a signed decimal-string `quantity_delta`, and optional `reference` and `reason`; quantities support up to three decimal places.

Categories and product details are shared across stores and can only be changed with a global catalog grant. Store employees with a store-scoped grant can add an existing product to their store and manage only that offer's positive decimal-string price (up to two decimal places) and availability. Records are deactivated instead of hard-deleted.

Public registration creates customers only; passwords must be at least 12 characters. Login is limited to five attempts per minute per email/IP, registration to three per minute per IP, password-reset requests to three per minute per email/IP, and issued tokens expire after 30 days. Reset links expire after 60 minutes; responses do not reveal whether an email is registered, and a successful reset revokes the account's existing Sanctum tokens. Configure `FRONTEND_URL` to the deployed React app and a real mail provider (`MAIL_MAILER`, `MAIL_HOST`, `MAIL_PORT`, `MAIL_SCHEME`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_FROM_ADDRESS`, and `MAIL_FROM_NAME`) before enabling recovery outside local development. The API returns HTTP 503 rather than logging reset tokens when the mailer is `log` or `array`, or the frontend URL is invalid or not HTTPS. The example `MAIL_MAILER=log` setting is for local development only.

Customer addresses are private to their owner. Address `PATCH` requests may include only the fields being changed. Active addresses have at most one default; creating the first address selects it automatically, removing the default promotes another active address, and clearing the last remaining default is prevented. Address mutations are serialized per customer and a database index guards against concurrent duplicate defaults.

The access-control seeder defines `administrator`, `manager`, `stockkeeper`, and `attendant` roles with composable permissions. Role grants can be scoped to a store; callers may only assign roles whose permissions they already hold, and only callers with `staff.administer` can grant the administrator role. To bootstrap the first administrator, run `php artisan db:seed` and then `php artisan markethub:admin:create` in the API directory. The command prompts for credentials and no default administrator password is stored in the repository.

Inventory balances are tracked per store offer. The API accepts decimal-string quantities with up to three fractional digits. Receipts and returns increase stock; sales and waste reduce it; adjustments may increase or reduce it. Adjustments and waste require a reason, all API movements record the authenticated actor, and attempts to reduce stock below zero return HTTP 409. Inventory responses and movement history are restricted to the requested store.

Checkout accepts `fulfillment_method` (`delivery` or `pickup`) and `items` containing product IDs and decimal-string quantities. Delivery requires an address, which is saved as an order snapshot. Product prices always come from the selected store's active offer; client-supplied prices and totals are rejected. Each item total is rounded half-up to cents before summing, using quantities with up to three decimal places. The seeded `MARKETHUB10` coupon applies a server-validated 10% discount to eligible orders. Payment is simulated and approved automatically, the delivery fee is zero, and stock movements are recorded in the same transaction as the confirmed order. Real payment processing is out of scope for the demo.

Store order queues default to open orders (`confirmed`, `preparing`, `ready`) and accept `status` and `per_page` filters. The permitted transitions are `confirmed` to `preparing` or `cancelled`, `preparing` to `ready`, and `ready` to `completed`. Cancelling is allowed only before preparation; it restores stock and marks the simulated payment as refunded in the same transaction. Each transition is stored in an append-only status history and returned to the customer for order tracking.

The POS allows one open shift per cashier and store. Opening, movement, and closing amounts are decimal strings with up to two fractional digits. Cash-in and cash-out movements require a reason and are stored in an append-only ledger; a cash-out cannot exceed the expected drawer balance. Close reconciliation computes expected cash as opening cash plus completed cash sales and cash-ins, minus cash-outs; card and Pix sales are excluded. The cash difference is the counted closing cash minus the expected amount. Each sale uses one payment method (`cash`, `debit_card`, `credit_card`, or `pix`), server-side offer prices, and the same atomic stock ledger as online orders. Cash sales require `cash_received` at least equal to the total and return the change due; non-cash sales cannot include cash tender.

Operational reports are limited to the requested store and require `reports.view`. Sales and top-product reports accept inclusive `from`/`to` dates (defaulting to the current month through today, with a maximum range of 366 days) and `channel` (`all`, `online`, or `pos`). The sales report counts paid online orders and POS sales; a `cashier_id` filter is available only with `channel=pos`. Top products combine historical order and POS item snapshots. The inventory report lists active store offers at or below their low-stock threshold, including offers without a recorded balance as zero stock.

The employee activity feed is limited to the requested store and requires `reports.view`. It records role changes, stock movements and threshold updates, order status changes, POS sales, cash register shift and drawer operations, and store-offer changes. It supports `action`, `actor_id`, inclusive `from`/`to` dates, and `per_page` (1–50, default 20). Entries are append-only and created in the same transaction as the corresponding operation; free-form notes, addresses, and credentials are not copied into activity metadata.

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

Execute os testes com `php artisan test`. O ambiente local atual usa SQLite; PostgreSQL é usado pelo workflow de CI da API e pela demonstração hospedada no Render + Neon. O CORS permite as origens do frontend definidas em `FRONTEND_ORIGINS`, com padrão `http://localhost:5173` no desenvolvimento; configure a origem exata do frontend publicado no servidor da API.

### API

- `GET /api/health` retorna o estado de saúde da API.
- `POST /api/v1/auth/register` cria uma conta de cliente e retorna um token bearer do Sanctum.
- `POST /api/v1/auth/login` emite um token; `GET /api/v1/auth/me` retorna o perfil autenticado; `POST /api/v1/auth/logout` revoga o token atual.
- `GET|POST /api/v1/auth/addresses` lista ou cadastra endereços privados do cliente autenticado; `PATCH /api/v1/auth/addresses/{address}` atualiza parcialmente um endereço; `DELETE /api/v1/auth/addresses/{address}` o desativa.
- `POST /api/v1/auth/forgot-password` envia um link temporário quando o e-mail está cadastrado; `POST /api/v1/auth/reset-password` valida o token e define uma nova senha.
- `PUT /api/v1/stores/{store}/employees/{user}/roles` atribui papéis a uma conta existente quando o solicitante tem `staff.manage` naquela loja.
- `GET /api/v1/stores/{store}/categories` lista categorias ativas com produtos oferecidos pela loja.
- `GET /api/v1/stores/{store}/products` lista produtos ativos e seus preços específicos da loja.
- `GET /api/v1/stores/{store}/products/{product}` retorna um produto ativo oferecido pela loja.
- `GET|POST /api/v1/admin/categories` lista ou cria categorias compartilhadas; `PATCH /api/v1/admin/categories/{category}` atualiza uma. Essas rotas exigem `catalog.manage` global.
- `GET|POST /api/v1/admin/products` lista ou cria dados-base compartilhados; `PATCH /api/v1/admin/products/{product}` atualiza um. Essas rotas exigem `catalog.manage` global.
- `GET|POST /api/v1/stores/{store}/catalog/offers` lista ou adiciona produtos à loja; `PATCH /api/v1/stores/{store}/catalog/offers/{offer}` altera somente o preço ou a disponibilidade daquela oferta. Essas rotas exigem `catalog.manage` na loja.
- `GET /api/v1/stores/{store}/inventory` lista o saldo de estoque da loja; requer `inventory.view`.
- `GET /api/v1/stores/{store}/inventory/movements` lista o histórico somente de acréscimo; requer `inventory.view`.
- `POST /api/v1/stores/{store}/inventory/{storeProduct}/movements` registra uma movimentação; requer `inventory.manage`.
- `PATCH /api/v1/stores/{store}/inventory/{storeProduct}/threshold` atualiza o limite de estoque baixo; requer `inventory.manage`.
- `POST /api/v1/stores/{store}/orders` cria um pedido online para o cliente autenticado. O cabeÃ§alho UUID opcional `Idempotency-Key` devolve o pedido original para a mesma chave e carga; reutilizar a chave com carga diferente retorna `409`.
- `GET /api/v1/orders` lista o histórico do cliente autenticado; `GET /api/v1/orders/{order}` retorna somente pedidos pertencentes a ele.
- `GET /api/v1/stores/{store}/orders` lista pedidos da loja; `GET /api/v1/stores/{store}/orders/{order}` retorna um pedido limitado à loja. Ambos exigem `orders.view`.
- `PATCH /api/v1/stores/{store}/orders/{order}/status` avança ou cancela um pedido; exige `orders.manage`.
- `GET /api/v1/stores/{store}/cash-register-shifts/current`, `POST /api/v1/stores/{store}/cash-register-shifts` e `POST /api/v1/stores/{store}/cash-register-shifts/{shift}/close` gerenciam o turno do caixa autenticado; exigem `pos.operate`.
- `GET|POST /api/v1/stores/{store}/cash-register-shifts/{shift}/movements` lista ou registra suprimentos/sangrias; exige `pos.operate`.
- `POST /api/v1/stores/{store}/pos/sales` registra uma venda presencial; exige `pos.operate`. O cabeÃ§alho UUID opcional `Idempotency-Key` aplica a mesma semÃ¢ntica de repetiÃ§Ã£o/conflito dos pedidos online.
- `GET /api/v1/stores/{store}/reports/sales`, `/top-products` e `/inventory` fornecem relatórios operacionais limitados à loja; exigem `reports.view`.
- `GET /api/v1/stores/{store}/activity` lista a trilha de atividades da loja; exige `reports.view`.

A listagem aceita `search`, `category` (slug da categoria) e `per_page` (1 a 50, padrão 12). Para criar dados de exemplo, execute `php artisan migrate --seed` em `apps/api`; o comando cria a loja `mercado-central` e um catálogo de exemplo. Os preços são retornados como strings decimais para preservar os centavos.

O inventário aceita `search`, `low_stock` e `per_page` (1 a 50, padrão 20). O histórico aceita `store_product_id`, `type` e `per_page` (1 a 50, padrão 20). Para registrar uma movimentação, envie `type`, `quantity_delta` como string decimal com sinal e, opcionalmente, `reference` e `reason`; são aceitas até três casas decimais.

Categorias e dados-base de produtos são compartilhados entre lojas e só podem ser alterados com uma permissão global de catálogo. Funcionários com permissão por loja podem adicionar um produto existente e alterar somente o preço positivo em string decimal (até duas casas) e a disponibilidade daquela oferta. Os registros são desativados em vez de removidos permanentemente.

O cadastro público cria somente contas de clientes; a senha deve ter ao menos 12 caracteres. O login é limitado a cinco tentativas por minuto por email/IP, o cadastro a três por minuto por IP, as solicitações de recuperação a três por minuto por email/IP e os tokens expiram após 30 dias. Os links expiram em 60 minutos; as respostas não revelam se um e-mail está cadastrado e uma redefinição bem-sucedida revoga os tokens Sanctum existentes. Configure `FRONTEND_URL` com a URL do React publicado e um provedor de e-mail real (`MAIL_MAILER`, `MAIL_HOST`, `MAIL_PORT`, `MAIL_SCHEME`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_FROM_ADDRESS` e `MAIL_FROM_NAME`) antes de habilitar a recuperação fora do desenvolvimento local. A API retorna HTTP 503 em vez de registrar tokens quando o mailer é `log` ou `array`, ou a URL do frontend é inválida ou não usa HTTPS. A configuração de exemplo `MAIL_MAILER=log` deve ser usada apenas no desenvolvimento local.

Os endereços de entrega são privados por cliente. Requisições `PATCH` podem enviar somente os campos alterados. Entre endereços ativos, no máximo um é padrão; o primeiro endereço vira padrão automaticamente, remover o padrão promove outro endereço ativo e não é possível deixar endereços ativos sem padrão. As alterações são serializadas por cliente e um índice do banco protege contra padrões duplicados em requisições concorrentes.

O seeder de controle de acesso define os papéis `administrator`, `manager`, `stockkeeper` e `attendant` com permissões combináveis. As atribuições podem ser limitadas a uma loja; o solicitante só pode conceder papéis cujas permissões já possui, e somente quem tem `staff.administer` pode conceder o papel de administrador. Para criar o primeiro administrador, execute `php artisan db:seed` e depois `php artisan markethub:admin:create` na pasta da API. O comando solicita as credenciais e nenhuma senha padrão de administrador fica no repositório.

O saldo é controlado por oferta da loja. A API recebe quantidades em strings decimais com até três casas; recebimentos e devoluções aumentam o saldo, vendas e perdas diminuem, e ajustes podem aumentar ou diminuir. Ajustes e perdas exigem justificativa, todas as movimentações feitas pela API registram o ator autenticado e tentativas de deixar o estoque negativo retornam HTTP 409. Saldos e histórico são limitados à loja solicitada.

O checkout recebe `fulfillment_method` (`delivery` ou `pickup`) e `items` com IDs de produtos e quantidades em strings decimais. A entrega exige um endereço, salvo como snapshot no pedido. Os preços são sempre obtidos da oferta ativa da loja; preços e totais enviados pelo cliente são rejeitados. O total de cada item é arredondado para centavos com regra half-up antes da soma, aceitando quantidades com até três casas decimais. O cupom semeado `MARKETHUB10` aplica desconto de 10% validado no servidor a pedidos elegíveis. O pagamento é simulado e aprovado automaticamente, a taxa de entrega é zero e as movimentações de estoque são registradas na mesma transação que confirma o pedido. Processamento real de pagamentos está fora do escopo da demonstração.

A fila de pedidos da loja mostra por padrão os pedidos abertos (`confirmed`, `preparing`, `ready`) e aceita filtros `status` e `per_page`. As transições permitidas são `confirmed` para `preparing` ou `cancelled`, `preparing` para `ready` e `ready` para `completed`. O cancelamento só é permitido antes da preparação; ele devolve o estoque e marca o pagamento simulado como reembolsado na mesma transação. Cada mudança é salva em um histórico append-only e retornada ao cliente para acompanhar o pedido.

O PDV permite um turno aberto por caixa e loja. Os valores de abertura, movimentação e fechamento são strings decimais com até duas casas. Suprimentos e sangrias exigem justificativa e ficam em um ledger append-only; uma sangria não pode exceder o saldo esperado do caixa. A conferência calcula o dinheiro esperado como o valor de abertura mais vendas em dinheiro e suprimentos, menos sangrias; cartão e Pix não entram nessa soma. A diferença é o dinheiro contado no fechamento menos o esperado. Cada venda aceita uma forma de pagamento (`cash`, `debit_card`, `credit_card` ou `pix`), usa o preço da oferta no servidor e atualiza o mesmo ledger de estoque do comércio online, na mesma transação. Vendas em dinheiro exigem `cash_received` igual ou maior que o total e retornam o troco; outras formas não aceitam dinheiro recebido.

Os relatórios operacionais são limitados à loja solicitada e exigem `reports.view`. Os relatórios de vendas e produtos mais vendidos aceitam datas inclusivas `from`/`to` (padrão: início do mês atual até hoje, com período máximo de 366 dias) e `channel` (`all`, `online` ou `pos`). O relatório de vendas considera pedidos online pagos e vendas do PDV; o filtro `cashier_id` só pode ser usado com `channel=pos`. Produtos mais vendidos combinam os snapshots históricos dos itens de pedidos e vendas presenciais. O relatório de estoque lista ofertas ativas da loja com saldo menor ou igual ao limite de estoque baixo; ofertas sem saldo registrado são consideradas como estoque zero.

A trilha de atividades é limitada à loja solicitada e exige `reports.view`. Ela registra alterações de papéis, movimentações e limites de estoque, mudanças de status de pedidos, vendas do PDV, operações de turno/gaveta e alterações de ofertas da loja. Aceita filtros `action`, `actor_id`, datas inclusivas `from`/`to` e `per_page` (1 a 50, padrão 20). Os registros são append-only e criados na mesma transação da operação correspondente; notas livres, endereços e credenciais não são copiados para os metadados.
