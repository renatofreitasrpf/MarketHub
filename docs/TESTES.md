# Estratégia e estado dos testes

## Comandos definidos pelo projeto

- Web (`apps/web`): `npm ci`, `npm run lint`, `npm test`, `npm run build`.
- API (`apps/api`): `composer install`, `php vendor/bin/pint --test`, `php artisan test`; o workflow usa PostgreSQL 17 e constrói o Dockerfile.

## Estado da auditoria em 2026-12-28

Existem 13 arquivos de teste Feature e 2 Unit PHP; a Web tem 8 arquivos de teste Vitest/Testing Library. Os manifests registram lint/build/test. CI remoto consultado teve execuções `success` em SHAs anteriores (ver [AUDITORIA.md](./AUDITORIA.md)). Nesta máquina Node/npm/PHP/Composer/Docker não estão disponíveis pelo PATH e `node_modules`/`vendor` estão ausentes; nenhum comando de build/lint/test local foi executado.

## Lacunas e foco

- E2E de browser e cross-browser não foram identificados.
- Incluir teste de concorrência/retry para pedidos e PDV se a idempotência for adotada.
- Manter cobertura de autorização negativa, isolamento por usuário/loja, estoque insuficiente, arredondamento de dinheiro, rollback e constraints PostgreSQL.
- Validar migrations em banco PostgreSQL descartável, sem apontar testes para produção.
- Validar acessibilidade manual com teclado/leitor de tela e automação semântica; não inferir WCAG a partir de lint.

## Evidência

Registrar commit, versões efetivas, comando, código de saída, resumo e ambiente. Nunca converter execução remota de outro SHA em resultado local deste checkout.
