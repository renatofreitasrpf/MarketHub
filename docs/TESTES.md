# Estratégia e estado dos testes

## Comandos definidos pelo projeto

- Web (`apps/web`): `npm ci`, `npm run lint`, `npm test`, `npm run build`.
- API (`apps/api`): `composer install`, `php vendor/bin/pint --test`, `php artisan test`; o workflow usa PostgreSQL 17 e constrói o Dockerfile.

## Estado da auditoria em 2026-12-28

Existem 13 arquivos de teste Feature e 2 Unit PHP; a Web tem 8 arquivos de teste Vitest/Testing Library. Validação local em runtimes portáteis alinhados à CI: Node 22.24.0/npm 10.9.9, `npm ci`, lint sem warnings, 45 testes em 8 arquivos e build passaram. PHP 8.4.29/Composer 2.11.4, `composer install`, Pint em toda a API e 100 testes passaram (101 total, 1 skip, 614 assertions). A API rodou com SQLite em memória; o teste de constraint PostgreSQL foi ignorado. Docker/PostgreSQL não estão disponíveis localmente. Evidências e commits em [AUDITORIA.md](./AUDITORIA.md).

## Lacunas e foco

- E2E de browser e cross-browser não foram identificados.
- Incluir teste de concorrência/retry para pedidos e PDV se a idempotência for adotada.
- Manter cobertura de autorização negativa, isolamento por usuário/loja, estoque insuficiente, arredondamento de dinheiro, rollback e constraints PostgreSQL.
- Validar migrations em banco PostgreSQL descartável, sem apontar testes para produção.
- Validar acessibilidade manual com teclado/leitor de tela e automação semântica; não inferir WCAG a partir de lint.

## Evidência

Registrar commit, versões efetivas, comando, código de saída, resumo e ambiente. Nunca converter execução remota de outro SHA em resultado local deste checkout. PR #50 teve build remoto verde; detalhes no registro de auditoria.
