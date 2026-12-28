# Estratégia e estado dos testes

## Comandos definidos pelo projeto

- Web (`apps/web`): `npm ci`, `npm run lint`, `npm test`, `npm run build`.
- Browser E2E (`apps/web`): `npm run test:e2e`; Playwright executa na demo publicada e consulta a API real sem criar pedidos/vendas.
- API (`apps/api`): `composer install`, `php vendor/bin/pint --test`, `php artisan test`; o workflow usa PostgreSQL 17 e constrói o Dockerfile.

## Estado da auditoria em 2026-12-28

Existem 13 arquivos Feature e 2 Unit PHP; a Web tem 9 arquivos Vitest/Testing Library. Validação local portátil: Node 22.24.0/npm 10.9.9, lint, 49 testes e build passaram; lint limpo após o PR #50. PHP 8.4.29/Composer 2.11.4, Composer install, Pint em toda a API e 105 testes passaram (106 total, 1 skip, 644 assertions). A API usou SQLite em memória; o teste específico de constraint PostgreSQL foi ignorado. Docker/PostgreSQL não estão disponíveis localmente. Idempotência de checkout/PDV foi integrada no PR #52; replay/conflict, retry web e CI PostgreSQL 17 passaram. Playwright cobre catálogo real, sacola, responsividade e contraste em Chromium/Firefox/WebKit. O workflow pós-deploy #18 (`52346996981`), após o PR #60, passou 12/12 casos em 43,9 s. Consulte [AUDITORIA.md](./AUDITORIA.md).

## Lacunas e foco

- E2E pós-deploy é deliberado: o workflow valida a demo após publicação da branch principal, preservando a origem CORS permitida e a API real.
- Cobertura E2E atual inclui catálogo real, sacola, entrada anônima no checkout e retorno preservando itens, link de salto, transição teclado vitrine/painel com foco, campos de acesso nomeados, busca/overflow em seis larguras e verificação de contraste de texto em fundos sólidos. Login autenticado, checkout confirmado e POS exigem contas e dados de teste isolados ainda não disponíveis. O cálculo de contraste não cobre fundos com imagem/gradiente nem equivale a uma auditoria WCAG completa.
- A execução local contra a versão publicada anterior à correção encontrou retorno de foco inconsistente no WebKit; após a correção, o workflow pós-deploy confirmou os seis casos cross-browser em 2026-12-28. Repetir após mudanças de UI relevantes.
- Manter cobertura de autorização negativa, isolamento por usuário/loja, estoque insuficiente, arredondamento de dinheiro, rollback e constraints PostgreSQL.
- Validar migrations em banco PostgreSQL descartável, sem apontar testes para produção.
- Validar acessibilidade manual com teclado/leitor de tela e automação semântica; não inferir WCAG a partir de lint.
- O teste de contraste E2E pode rodar localmente contra o build; para validar texto do catálogo real, usar somente a regressão pós-deploy, pois a API pública não autoriza CORS para origem localhost.

## Evidência

Registrar commit, versões efetivas, comando, código de saída, resumo e ambiente. Nunca converter execução remota de outro SHA em resultado local deste checkout. PR #50 teve build remoto verde; detalhes no registro de auditoria.

## CI da API e cobertura Pint — 2026-12-28

- PR #55 (`e3ed846`, merge `2f1a0fd`) removeu a lista fixa de caminhos da verificação Pint; `api-tests.yml` executa `php vendor/bin/pint --test` sem argumentos de caminho.
- Workflow API `52305957514` passou no commit de merge. O job inclui PostgreSQL 17, Pint, `php artisan test --compact` e `docker build`.
- A execução PostgreSQL/Docker permanece não reproduzida neste computador; o resultado remoto não é descrito como execução local.

## Reexecução local da regressão da sacola — 2026-12-28

- `npm run lint`: passou.
- `npm test -- --run`: 10 arquivos e 62 testes passaram.
- `npm run build`: passou (TypeScript e Vite).
- Playwright serial contra o Vite local com proxy temporário para a API real: 12/12 em Chromium, Firefox e WebKit. O proxy não foi incluído no código entregue.
- Após o merge de `c241110`, deploy `52360857597` passou; Playwright pós-deploy `52360993257` passou 12/12 em 39 s na URL pública, Chromium, Firefox e WebKit.
- A sacola é aberta, fechada por Escape e tem o foco de volta verificado antes da troca de viewport; em seguida, sua geometria interna e posição na tela são verificadas em 320, 360, 390, 768, 1280 e 2560 px. A busca continua verificando overflow do documento nas mesmas larguras.

## Regressão de foco entre views — 2026-12-28

- PR #65 adicionou um E2E para ativar o painel da loja e retornar à vitrine usando Enter, confirmar foco no conteúdo principal nas duas transições e verificar os nomes acessíveis dos campos Loja, E-mail e Senha.
- A jornada foi reproduzida manualmente na demo publicada no Chromium. Após o merge `d02a430` e deploy Pages #74, a regressão pós-deploy #22 (`52364762077`) passou 15/15 testes em 41,2 s nos três motores configurados.
- O cenário exercita apenas a tela de acesso não autenticada; não valida leitor de tela, autenticação, checkout ou PDV.

## Responsividade do acesso ao painel — 2026-12-28

- PR #67 adicionou verificação E2E dos campos Loja, E-mail e Senha da tela não autenticada do painel em 320, 360, 390, 768, 1280 e 2560 px. O teste confirma visibilidade, limites horizontais de cada campo e ausência de overflow horizontal do documento.
- A jornada foi reproduzida manualmente na demo publicada nos seis breakpoints. Após o merge `7233883` e deploy Pages #76, a regressão pós-deploy #24 (`52366780552`) passou 18/18 em 48,2 s nos três motores configurados.
- O resultado cobre somente esse estado da tela do painel; não atesta outras views, autenticação ou conformidade WCAG.

## Entrada anônima no checkout — 2026-12-28

- PR #69 adicionou regressão E2E para o visitante abrir o checkout a partir da sacola, confirmar que a tela pede acesso à conta e que a ação de confirmar pedido não está disponível sem autenticação, e voltar à sacola sem perder o produto.
- Após o merge `a9a7d74` e deploy Pages #78, a regressão pós-deploy #26 (`52379736147`) passou 21/21 em 55,0 s em Chromium, Firefox e WebKit.
- O cenário não envia pedido nem usa credenciais; valida apenas a barreira e o retorno da jornada anônima. Não comprova login, validação de endereço, estoque, pagamento ou confirmação autenticada.

## Overflow estreito no checkout anônimo — 2026-12-28

- A reprodução na demo publicada encontrou overflow horizontal com janela de 320 px e scrollbar clássica de 15 px: a área útil era 305 px, mas `html`/`body` mantinham largura mínima global de 320 px.
- PR #71 removeu o mínimo global e ampliou a regressão de checkout para larguras CSS de 305, 320, 360, 390 e 768 px, verificando que a largura do documento não exceda a área útil.
- Após o merge `6e6e023`, o deploy Pages run 80 passou; a regressão pós-deploy run 28 (`52381547029`) passou 21/21 em 1m53s nos motores Chromium, Firefox e WebKit.
- A cobertura é limitada à jornada anônima do checkout. Não representa auditoria de overflow de todas as views nem valida checkout autenticado.

## Limites dos controles do checkout — 2026-12-28

- PR #73 verifica, em 305, 320, 360, 390 e 768 CSS px, que o botão de retorno, campos E-mail/Senha e ação de continuidade estão visíveis e contidos na largura útil, além de preservar a checagem de overflow do documento.
- O build do PR passou: 10 arquivos Vitest e 62 testes. Após o merge `b6668d5` e deploy Pages run 82, a regressão pós-deploy run 30 (`52383562214`) passou 21/21 em 1m51s nos motores Chromium, Firefox e WebKit.
- O caso continua sendo checkout anônimo: não verifica autenticação, validação do formulário após envio, estoque, pagamento ou conclusão de pedido.
