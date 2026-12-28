# Estratégia e estado dos testes

## Comandos definidos pelo projeto

- Web (`apps/web`): `npm ci`, `npm run lint`, `npm test`, `npm run build`.
- Browser E2E (`apps/web`): `npm run test:e2e`; Playwright executa na demo publicada e consulta a API real sem criar pedidos/vendas.
- API (`apps/api`): `composer install`, `php vendor/bin/pint --test`, `php artisan test`; o workflow usa PostgreSQL 17 e constrói o Dockerfile.

## Estado da auditoria em 2026-12-28

Existem 13 arquivos Feature e 2 Unit PHP; a Web tem 9 arquivos Vitest/Testing Library. Validação local portátil: Node 22.24.0/npm 10.9.9, lint, 49 testes e build passaram; lint limpo após o PR #50. PHP 8.4.29/Composer 2.11.4, Composer install, Pint em toda a API e 105 testes passaram (106 total, 1 skip, 644 assertions). A API usou SQLite em memória; o teste específico de constraint PostgreSQL foi ignorado. Docker/PostgreSQL não estão disponíveis localmente. Idempotência de checkout/PDV foi integrada no PR #52; replay/conflict, retry web e CI PostgreSQL 17 passaram. Playwright cobre catálogo real e sacola em Chromium/Firefox/WebKit; execução local contra a demo anterior à correção passou em 5/6 casos e revelou perda de foco no WebKit. Correção e teste de componente passaram; E2E pós-deploy em CI ainda aguarda o PR atual. Consulte [AUDITORIA.md](./AUDITORIA.md).

## Lacunas e foco

- E2E pós-deploy é deliberado: o workflow valida a demo após publicação da branch principal, preservando a origem CORS permitida e a API real.
- Cobertura E2E atual limita-se ao catálogo e à sacola; login/checkout/POS exigem contas e dados de teste isolados ainda não disponíveis.
- A execução local contra a versão publicada anterior à correção encontrou retorno de foco inconsistente no WebKit; teste de componente valida a correção, e o próximo deploy deve confirmar os seis casos cross-browser.
- Manter cobertura de autorização negativa, isolamento por usuário/loja, estoque insuficiente, arredondamento de dinheiro, rollback e constraints PostgreSQL.
- Validar migrations em banco PostgreSQL descartável, sem apontar testes para produção.
- Validar acessibilidade manual com teclado/leitor de tela e automação semântica; não inferir WCAG a partir de lint.

## Evidência

Registrar commit, versões efetivas, comando, código de saída, resumo e ambiente. Nunca converter execução remota de outro SHA em resultado local deste checkout. PR #50 teve build remoto verde; detalhes no registro de auditoria.
