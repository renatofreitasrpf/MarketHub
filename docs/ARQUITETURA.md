# Arquitetura

## Visão

Monorepo com frontend estático React/TypeScript em `apps/web` e API Laravel em `apps/api`. O browser chama a API JSON; a API é fonte de verdade para autenticação, permissão, preço, estoque e regras de pedido. PostgreSQL é usado na hospedagem/CI; SQLite é a configuração local documentada. A demo usa GitHub Pages, Render e Neon.

## Backend

- Rotas REST em `routes/api.php`; Sanctum protege áreas privadas e middleware `store.permission` exige autorização contextual por loja.
- Controllers validam request e delegam regras transacionais a serviços de domínio. API Resources controlam a representação serializada.
- Models/Eloquent e migrations representam loja, ofertas, estoque, pedidos, caixa, equipe, clientes e auditoria.
- `Money` opera em unidades menores inteiras; `InventoryQuantity` normaliza quantidades decimais.
- Operações de estoque/pedido/PDV usam transações e lock de linhas; snapshots preservam nome/SKU/preço dos itens históricos.

## Frontend e integração

- `App.tsx` coordena as views; funcionalidades são organizadas em `features/` e carregadas sob demanda em partes.
- `lib/api.ts` concentra URL, timeout, JSON, erros e tipos de resposta. Token Sanctum permanece em memória do browser.
- Catálogo público usa API real; a UI não deve esconder erro de integração com catálogo mockado.

## Deploy

- Pages compila `apps/web` com Node 22; API usa Docker PHP 8.4 + Apache, Render e PostgreSQL externo.
- API executa migrações no entrypoint; hook inicial do Blueprint pode semear catálogo e bootstrap de administrador. São caminhos diferentes e devem permanecer documentados.
- O detalhe de infraestrutura e variáveis está em [DEPLOY.md](./DEPLOY.md); decisões e limitações em [DECISOES_TECNICAS.md](./DECISOES_TECNICAS.md).

## Limites conhecidos da auditoria

Não foi possível executar aplicação localmente nesta sessão. A topologia de hospedagem foi lida em arquivos versionados, mas configuração privada, rede, backups, métricas e estado do banco remoto não foram auditados.
