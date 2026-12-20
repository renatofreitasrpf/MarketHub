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

Para validar o frontend, execute `npm test`, `npm run lint` e `npm run build` dentro de `apps/web`.

## Status

A fundação do projeto está definida. O protótipo do catálogo está em andamento; a API Laravel ainda será iniciada.
