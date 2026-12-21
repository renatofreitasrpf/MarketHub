# MarketHub

[Read in English](README.en.md).

MarketHub é uma plataforma híbrida para supermercados, com compras online e vendas presenciais usando catálogo, estoque e operações compartilhados.

A IA é usada como ferramenta de apoio no planejamento, implementação, documentação, revisão e testes. As decisões técnicas, validação e responsabilidade pelo código são do autor.

[Acessar demonstração](https://renatofreitasrpf.github.io/MarketHub/).

A primeira versão atenderá uma loja, mas o domínio será preparado para suportar outras. A entrega será incremental: catálogo e estoque primeiro, depois pedidos online, PDV completo e relatórios operacionais.

## Tecnologias previstas

- **Web:** React, TypeScript e Tailwind CSS
- **API:** PHP e Laravel, com Laravel Sanctum para autenticação
- **Dados:** MySQL
- **Qualidade:** Pest ou PHPUnit para a API, testes do frontend e GitHub Actions
- **Desenvolvimento local:** Docker
- **Hospedagem:** frontend estático no GitHub Pages; API e banco hospedados separadamente

## Plano do projeto

Consulte [docs/PLANO_DO_PROJETO.md](docs/PLANO_DO_PROJETO.md) para ver o escopo do produto, os princípios de arquitetura, as etapas e as metas de qualidade.

## Desenvolvimento local

```powershell
cd apps/web
npm install
if (-not (Test-Path .env.local)) { Copy-Item .env.example .env.local }
npm run dev
```

Em outro terminal, inicie a API:

```powershell
cd apps/api
composer install
if (-not (Test-Path .env)) { Copy-Item .env.example .env }
if (-not (Test-Path database/database.sqlite)) { New-Item -ItemType File database/database.sqlite | Out-Null }
php artisan key:generate
php artisan migrate
php artisan serve
```

Para validar, execute `npm test`, `npm run lint` e `npm run build` em `apps/web`; em `apps/api`, execute `php artisan test`.

A vitrine e o painel da loja usam a URL configurada em `VITE_API_BASE_URL`. Clientes podem criar conta ou entrar, escolher entrega ou retirada e confirmar pedidos; a API valida estoque e calcula os preços e o total. O pagamento é simulado, sem cobrança real. Para o GitHub Pages, configure as variáveis de repositório `VITE_API_BASE_URL` e `VITE_STORE_SLUG`; na API, inclua a origem do site em `FRONTEND_ORIGINS`. Os tokens ficam somente na memória do navegador.

## Status

A vitrine usa o catálogo da API; o checkout online simulado, o histórico de pedidos do cliente e a fila operacional da loja estão disponíveis. Funcionários podem filtrar pedidos por status, consultar itens e histórico, e solicitar transições permitidas pela API; o dashboard de pedidos funciona separadamente dos relatórios. O backend mantém autorização e transições como fonte de verdade. O backend usa SQLite localmente; MySQL/Docker ainda não está configurado.
