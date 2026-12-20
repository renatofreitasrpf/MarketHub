# MarketHub

[Read in English](README.en.md).

MarketHub é uma plataforma híbrida para supermercados, com compras online e vendas presenciais usando catálogo, estoque e operações compartilhados.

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

## Status

A fundação, o catálogo público e a autenticação inicial com permissões de funcionários estão disponíveis. O estoque está sendo desenvolvido com movimentações transacionais; endpoints administrativos serão adicionados em uma etapa separada e protegidos por permissões. O backend usa SQLite localmente; MySQL/Docker ainda não está configurado.
