# Auditoria técnica MarketHub — Fase 0

**Data:** 2026-12-28

**Escopo:** estado versionado do repositório no commit `a0ae343` (`docs/readme-ci-badges`), comparação com `origin/main` `7eebc92`, inspeção de documentação, manifests, rotas, serviços, modelos, migrations, testes, CI e deploy.
**Modo:** auditoria estática e validação local isolada; nenhuma alteração de banco remoto, release ou deploy.

**Atualização do status:** após o merge do PR #63, `main` avançou até `cd34ddb`. Os achados abaixo permanecem como registro da auditoria inicial; AUD-01 e AUD-02 foram reavaliados com os workflows e merges posteriores descritos neste documento.

## Resumo executivo

O MarketHub já é uma demonstração full-stack funcional por áreas, não um CRUD vazio: catálogo conectado à API, autenticação Sanctum, recuperação de senha, endereços, pedidos online com pagamento simulado, operação de pedidos, estoque, PDV/caixa, relatórios e trilha de atividades. Há boa separação entre controllers, serviços, recursos, enums e value objects; operações críticas usam transações e bloqueio de linhas. O escopo publicado declara explicitamente que não é produção comercial e não deve receber dados reais.

**Nenhum P0 foi demonstrado nesta auditoria.** Isso não equivale a certificação de segurança. Node/PHP/Composer foram obtidos como runtimes portáteis temporários porque não estavam no PATH; Docker/PostgreSQL não estão disponíveis localmente. As dependências instaladas ficaram em diretórios ignorados (`node_modules`/`vendor`), e os testes da API usaram SQLite em memória.

## Evidências verificadas

- Web: `apps/web/package.json` declara React 19, TypeScript 7, Vite 8, Tailwind 4, Vitest 5 e oxlint; scripts de build (`tsc -b && vite build`), lint e teste. Há lockfile npm.
- API: `apps/api/composer.json` declara PHP `^8.3`, Laravel `^13.17`, Sanctum `^4.0` e PHPUnit `^12.5`; o lockfile contém Laravel `v13.48.0` e Sanctum `v4.5.0`.
- Persistência: 17 migrations, com domínios de usuários, catálogo, loja/ofertas, estoque, permissões, pedidos/histórico, PDV/caixa, auditoria, endereços e cupons; existem constraints PostgreSQL e índice parcial de endereço padrão.
- Rotas: endpoints de health, auth/perfil/endereços, catálogo público e administrativo, ofertas por loja, pedidos do cliente e operação, estoque, equipe/papéis, caixa/PDV, relatórios e atividade.
- Testes declarados: 13 arquivos Feature e 2 Unit PHP; 8 arquivos de teste web. Verificação local posterior: Web 8 arquivos/48 testes passaram; API 106 testes, 105 passaram, 1 foi ignorado, 644 assertions. Contagem não mede cobertura nem qualidade.
- Validação Web local: Node `v22.24.0`, npm `10.9.9`; `npm ci --no-audit --no-fund`, lint, `npm test` e `npm run build` passaram. O lint ainda imprime um warning preexistente `react(set-state-in-effect)` na base main; a correção está no PR #50.
- Validação API local: PHP `8.4.29`, Composer `2.11.4`; `composer install --no-interaction --prefer-dist`, `php vendor/bin/pint --test` (todos os PHPs) e `php artisan test --compact` passaram. O único skip é teste de constraint exclusivo de PostgreSQL; CI usa PostgreSQL 17 e não foi reproduzido localmente.
- CI atual: `.github/workflows/api-tests.yml` executa Pint sem limitar caminhos explícitos, testes com PostgreSQL 17 e build Docker. A alteração entrou no PR #55 e o run `52305957514` passou no commit de merge `2f1a0fd`.
- Workflow web usa Node 22, `npm ci`, lint, Vitest e build antes de Pages. PR #50: `build` sucesso e `deploy` ignorado em evento de pull request. PR #51 contém documentação e não altera runtime.
- Últimas execuções remotas consultadas na API do GitHub em 2026-12-28: API `success` em `57ba6a5`; Pages `success` em `8d42f93`. São evidências remotas históricas desses SHAs, não execução deste checkout nem prova de estado atual do serviço.
- Git: checkout limpo em `docs/readme-ci-badges`; há branches antigas e três worktrees de agentes além desta. `origin/main` está em `7eebc92`; HEAD atual é `a0ae343`. Nenhum branch/worktree foi removido ou alterado.
- Documentação existente: READMEs PT/EN, `PLANO_DO_PROJETO.md`, `ARTIGO_LINKEDIN.md` e README da API. Exemplos de ambiente estão versionados; arquivos `.env` reais não foram listados pelo Git.

## Classificação por área

| Área | Classificação | Evidência / limite |
| --- | --- | --- |
| Catálogo, busca e categorias | Implementada; validação local não executada | Rotas públicas, componentes e testes web/API; CI remota recente passou em SHA anterior. |
| Cadastro, login, logout e Sanctum | Implementada; validação local não executada | `AuthController`, rotas protegidas, rate limits e `AuthTest`. |
| Recuperação de senha | Implementada com dependência externa | Link limitado e revogação dos tokens; produção precisa SMTP e URL HTTPS. Não foi testado SMTP real. |
| Perfil e endereços | Implementada; validação local não executada | Endpoints autenticados, propriedade do cliente e índice parcial de endereço padrão. |
| Checkout/pedidos online | Implementada para demonstração | Preço/total no servidor, cupom e snapshots; estado inicial marca pagamento como simulado/paid. Sem gateway real ou idempotência explícita. |
| Estoque | Implementada | Ledger, saldo, validação de sinal/estoque e bloqueio transacional; concorrência não foi executada nesta sessão. |
| Operação de pedidos | Implementada | Transições enumeradas, bloqueio de pedido, histórico e estorno de estoque em cancelamento permitido. |
| PDV/caixa | Implementada para demonstração | Turnos, movimentos, métodos simulados, caixa e integração com estoque. Integração/adquirência não existe por escopo. |
| Equipe/permissões | Parcial em relação a suíte administrativa completa | Atribuição de papéis a contas existentes; não há fluxo completo de convite, contratação, bloqueio ou CRUD de equipe identificado. |
| Relatórios/atividade | Implementada em escopo inicial | Vendas, produtos, estoque e atividade por loja; sem exportação e sem evidência de auditoria independente. |
| PostgreSQL | Implementado e coberto em CI | Teste específico verifica constraint; suíte local indisponível. Migrações de produção não foram executadas. |
| UI responsiva e acessibilidade | Parcialmente implementada; conformidade não validada | Vitrine e entrada do painel têm alguns cenários E2E de teclado, contraste e breakpoints; outras views/estados e leitor de tela continuam pendentes. |
| E2E e browser matrix | Parcialmente implementada e validada nos cenários automatizados | Playwright cobre vitrine/sacola, busca, contraste selecionado, navegação para login do painel e responsividade dos campos; não é cobertura completa do produto. |
| Segurança operacional, backups e observabilidade | Parcial/não validada | Controles de aplicação e limites de demo documentados; configuração real de host, backup, retenção, alertas e resposta a incidente não foi auditada. |
| Produção comercial | Fora do escopo declarado | Sem pagamentos reais, SLA, multi-loja comercial, dados reais ou garantias de disponibilidade. |

## Backlog priorizado

Cada item contém evidência, arquivos, impacto, dependências, proposta, aceite, testes e status conforme solicitado. “Não iniciado” significa backlog, não defeito confirmado.

### AUD-01 — Execução local reproduzível (P2, parcialmente concluído; CI cobre PostgreSQL/Docker)

- **Descrição/evidência:** Node/npm/PHP/Composer foram configurados de forma portátil em diretório temporário; web e API passaram lint/test/build compatíveis. Não há Docker nem PostgreSQL isolado local.
- **Arquivos:** manifests/lockfiles em `apps/web/` e `apps/api/`; `README.md`; workflows.
- **Impacto:** não é possível repetir localmente os cenários PostgreSQL/Docker; não há falha de release demonstrada, pois o CI os executa.
- **Dependências:** toolchain compatível e Docker disponíveis localmente, caso se queira reproduzir a pipeline sem depender do GitHub Actions.
- **Solução:** manter versões portáteis alinhadas à CI; completar validação com PostgreSQL 17 e build Docker em runner/ambiente descartável.
- **Aceite/testes:** npm ci + lint/test/build; Composer install + Pint + PHPUnit/SQLite passaram localmente. PostgreSQL 17 e Docker continuam pendentes; resultado está registrado acima.

### AUD-02 — Cobertura de formatação PHP no CI (P2, concluído e validado; PR #55)

- **Descrição/evidência:** a auditoria inicial encontrou cinco caminhos explícitos. O PR #55 removeu essa lista e `api-tests.yml` agora roda `php vendor/bin/pint --test` no padrão do projeto, sem restrição por caminho.
- **Arquivos:** `.github/workflows/api-tests.yml`.
- **Impacto:** resolvido para os arquivos cobertos pelo padrão de descoberta do Pint.
- **Dependências:** nenhuma pendente.
- **Solução/status:** integrado pelo commit `e3ed846`, PR #55, merge `2f1a0fd`.
- **Aceite/testes:** workflow API #55 (`52305957514`) concluiu com sucesso; o job executou Pint, testes com PostgreSQL 17 e build Docker.

### AUD-03 — Repetição de submissões de compra/venda (P2, validado e integrado no PR #52)

- **Descrição/evidência:** antes do PR #52, serviços de pedido e PDV não aceitavam chave de idempotência. Agora aceitam UUID opcional; o web envia chave estável para o mesmo payload e muda a chave quando a carga muda.
- **Arquivos:** `OrderService.php`, `PosSaleService.php`, controllers de pedido/PDV, `OnlineCheckout.tsx` e dashboard POS.
- **Impacto:** mitiga retry e duplo envio nos clientes atualizados; clientes externos sem `Idempotency-Key` ainda podem criar operações repetidas.
- **Dependências:** migration aditiva validada no CI PostgreSQL 17; sem gateway real.
- **Solução:** salvar hash da carga e chave/recurso na mesma transação do pedido ou venda, com escopo por loja, ator e tipo de operação.
- **Aceite/testes:** SQLite local comprova replay, conflito de payload e uma única baixa de estoque; testes web comprovam retenção da chave em retry; checks de API e build passaram no PR #52.

### AUD-04 — E2E e regressão cross-browser ausentes (P2, concluído no escopo atual; PR #53 integrado)

- **Descrição/evidência:** foi adicionada suíte Playwright para catálogo real, inclusão na sacola, Escape/retorno de foco e busca/overflow mobile nos motores Chromium, Firefox e WebKit.
- **Arquivos:** `apps/web/package.json`, `apps/web/playwright.config.ts`, `apps/web/e2e/storefront.spec.ts`, `apps/web/src/features/cart/CartDrawer.tsx`, `apps/web/src/features/cart/CartDrawer.test.tsx`, `.github/workflows/web-e2e.yml`.
- **Impacto:** UI/API públicas e comportamento de sacola/teclado recebem regressão cross-browser; checkout autenticado e PDV seguem sem cenário automatizado por falta de contas e dados isolados.
- **Dependências:** workflow após deploy da main, para usar a origem CORS publicada e API real sem fixtures mutáveis.
- **Solução:** smoke E2E pós-deploy, sem mocks nem gravações, upload de diagnósticos em falha e teste de componente da restauração de foco.
- **Aceite/testes:** lint, build e 49 testes web passaram antes do merge. Playwright na versão publicada anterior à correção passou em 5/6 e confirmou falha de foco em WebKit; a correção e o teste Vitest foram incluídos no PR #53. Após o merge `5a76b83`, o workflow pós-deploy `Web browser regression` (run 52302815233) passou 6/6 casos em 37,5 s. O escopo cobre catálogo/sacola, não autenticação, checkout ou PDV.

### AUD-05 — Acessibilidade WCAG 2.2 AA não validada (P2, parcialmente implementado; conformidade não declarada)

- **Descrição/evidência:** marcação acessível existe em partes; não há relatório automatizado/manual de todas as views nem evidência de teclado/leitor de tela/contraste.
- **Arquivos:** `apps/web/src/components/SkipLink.tsx`, `apps/web/src/App.tsx`, views de checkout/contas/administração/operação/PDV e `apps/web/src/index.css`.
- **Impacto:** barreiras de uso podem persistir em loja, carrinho, checkout e painéis.
- **Dependências:** roteiro e ferramenta de auditoria; critérios WCAG alinhados ao escopo.
- **Solução/status:** link para pular navegação nas views principais, estilo de foco global, `main` focável como destino e semântica/foco/scroll do diálogo da sacola reforçados. O teste cross-browser também capturou e corrigiu o link de salto sendo pulado no WebKit.
- **Validação:** `npm ci`, lint, build e 62 testes unitários passaram localmente; teste E2E específico do link de salto passou em Chromium, Firefox e WebKit (3/3). A suíte E2E completa não foi validada localmente porque este checkout não tem `VITE_API_BASE_URL`; cenários existentes de catálogo precisam da API publicada.
- **Contraste observado/corrigido:** inspeção automatizada da loja publicada encontrou texto normal entre 3,51:1 e 3,78:1 em superfícies claras (categorias, subtítulos e metadados) e um rótulo verde em 3,76:1. Os tokens de texto auxiliar foram escurecidos de `#78877c` para `#58695c`, categorias de `#7c8d80` para `#536557` e o rótulo pequeno de `#4d8c5f` para `#376d47`. Razões calculadas para as combinações sólidas usadas: 5,22:1 ou mais nos fundos claros verificados.
- **Regressão adicionada:** Playwright calcula contraste de texto renderizado em fundos sólidos nos três motores e nas larguras 320, 360, 390, 768, 1280 e 2560 px. Imagens/gradientes são excluídos do cálculo; o teste não certifica todas as telas nem conformidade WCAG. No build local, o scanner passou 3/3; CORS bloqueia os dados da API para origem localhost, portanto essa execução local cobriu o estado de erro sem produtos. A suíte integrada pós-deploy continua sendo necessária para avaliar o catálogo real.
- **Integração pós-deploy:** após o merge do PR #60 (`1359642`), o workflow `Web browser regression` #18 (run `52346996981`) passou 12/12 casos em 43,9 s nos três motores, contra o catálogo/API publicados. Isso valida apenas os cenários automatizados registrados, não todas as telas nem certificação WCAG.
- **Navegação por views:** o PR #65 adicionou E2E para entrar no painel da loja e voltar à vitrine com Enter, confirmar foco no `main` após cada transição e localizar os campos Loja/E-mail/Senha por nome acessível. Após o merge `d02a430`, o workflow pós-deploy #22 (`52364762077`) passou 15/15 em 41,2 s nos motores configurados; o fluxo foi também reproduzido manualmente no Chromium. Isso não inclui autenticação bem-sucedida nem leitor de tela.
- **Responsividade do acesso ao painel:** o PR #67 adicionou E2E que mantém os campos Loja/E-mail/Senha visíveis e dentro do viewport e verifica ausência de overflow horizontal em 320, 360, 390, 768, 1280 e 2560 px. A verificação manual na demo publicada confirmou os seis tamanhos. Após o merge `7233883` e deploy Pages #76, a regressão pós-deploy #24 (`52366780552`) passou 18/18 em 48,2 s nos motores configurados. O cenário não verifica login autenticado nem outras views.
- **Entrada anônima no checkout:** o PR #69 adicionou um E2E que abre checkout pela sacola, verifica a solicitação de acesso e a ausência da ação de confirmação sem sessão, e retorna preservando o produto. Após o merge `a9a7d74` e deploy Pages #78, a regressão pós-deploy #26 (`52379736147`) passou 21/21 em 55,0 s nos três motores configurados. Não envia pedido nem usa credenciais e não valida checkout autenticado, estoque ou pagamento.
- **Overflow estreito no checkout:** a reprodução na demo identificou que o mínimo global de 320 px em `html`/`body` excedia a área útil de 305 px numa janela de 320 px com scrollbar clássica. O PR #71 removeu o mínimo e adicionou regressão E2E em 305, 320, 360, 390 e 768 px. Após o merge `6e6e023` e deploy Pages run 80, o workflow pós-deploy run 28 (`52381547029`) passou 21/21 em 1m53s em Chromium, Firefox e WebKit. Evidência restrita à jornada anônima de checkout; não implica verificação das demais views.
- **Limites dos controles do checkout:** o PR #73 ampliou a regressão para conferir visibilidade e limites geométricos do retorno à sacola, e-mail, senha e continuidade nas mesmas cinco larguras. O build passou 62/62 testes unitários; após o merge `b6668d5` e deploy Pages run 82, o workflow pós-deploy run 30 (`52383562214`) passou 21/21 em 1m51s nos três navegadores. Sem autenticação nem submissão de pedido.
- **Responsividade observada:** o fluxo real de busca do catálogo não apresentou overflow horizontal em 320, 360, 390, 768, 1280 e 2560 px nos três motores Chromium, Firefox e WebKit (18 combinações de viewport/motor, executadas contra a URL publicada). Isso não cobre todas as telas, estados ou critérios visuais do checklist.
- **Pendente/aceite:** validar manualmente leitor de tela e revisar contraste, responsividade visual, fluxos de teclado e controles nas demais telas/estados; relatar findings e não declarar conformidade WCAG sem auditoria completa. Testes locais e E2E selecionados não equivalem a certificação.
### AUD-06 — Testes de implantação/migração e operação de demo (P2, não iniciado)

- **Descrição/evidência:** container executa `php artisan migrate --force` na inicialização; Render Blueprint declara hook de bootstrap inicial. Esta auditoria não acessou configurações privadas, backups, alertas nem ambiente de staging.
- **Arquivos:** `apps/api/docker/entrypoint.sh`, `render.yaml`, migrations, workflow API.
- **Impacto:** regressões de migração/boot e recuperação da demo podem não ser detectadas antes de alteração remota.
- **Dependências:** ambiente descartável/staging sem dados reais; acesso não necessário nesta fase.
- **Solução:** validar sequência de deploy e rollback em ambiente isolado e documentar limites operacionais; nunca rodar migration destrutiva/reset/seed em produção.
- **Aceite/testes:** build inicial e upgrade de schema em PostgreSQL descartável; health check e smoke pós-deploy documentados.

### AUD-07 — Escopo “V1.0.0” e limitações de demo (P2, documentação; em revisão)

- **Descrição/evidência:** plano/README descrevem demo de uma loja por vez e pagamentos simulados, mas ainda é necessária checklist objetiva do que bloqueia tag/release 1.0.0.
- **Arquivos:** `docs/PLANO_DO_PROJETO.md`, READMEs, `docs/ARTIGO_LINKEDIN.md`.
- **Impacto:** risco de apresentar demo como sistema comercial pronto.
- **Dependências:** critérios do checklist e validação de lançamento.
- **Solução:** manter limitações visíveis e vincular release a checks reproduzíveis.
- **Aceite/testes:** texto de lançamento distingue demo de produção; checklist não marca item não testado como concluído.

### AUD-08 — Restauração de foco da sacola e limites em viewport (P2, correção validada localmente)

- **Evidência:** o teste E2E com a versão publicada anterior à correção perdeu o foco de volta ao botão que abre a sacola no WebKit.
- **Causa tratada:** o foco era restaurado no cleanup do drawer, antes de o React concluir a remoção do diálogo. A restauração agora é repetida no próximo frame após `onClose`, usando uma referência estável ao botão de abertura.
- **Arquivos:** `apps/web/src/App.tsx`, `apps/web/e2e/storefront.spec.ts`.
- **Validação local:** Node 22.24.0/npm 10.9.9; lint, build e 62 testes unitários passaram. A suíte Playwright completa passou 12/12 em Chromium, Firefox e WebKit contra a API real por proxy local. A sacola também foi verificada em 320, 360, 390, 768, 1280 e 2560 px; o teste de busca compara a largura do documento com `documentElement.clientWidth` para não mascarar overflow com a largura incluindo scrollbar.
- **Pós-deploy:** PR #62 foi mesclado em `c241110`; deploy `52360857597` concluiu com sucesso e o workflow `Web browser regression` #20 (`52360993257`) passou 12/12 em 39 s contra a origem publicada nos três navegadores.
- **Limites:** o proxy foi somente configuração temporária local de validação e não foi mantido no produto. O Playwright padrão continua validando a origem publicada no workflow pós-deploy. Isso não substitui auditoria visual/manual das demais telas.

## Riscos e não conclusões

- Não foi feito scan certificado de segredo/histórico, pentest, threat modeling formal nem auditoria de ambiente remoto. A presença de `.env.example` e ausência de `.env` rastreado não provam que nenhum segredo já tenha sido exposto.
- Não se afirma conformidade legal/LGPD, WCAG, segurança de produção, cobertura total ou disponibilidade.
- O cadastro é público e pedidos usam identidade autenticada; validação/escopo foram inspecionados estaticamente, mas ataques automatizados não foram executados.
- A migration/index parcial e constraints PostgreSQL foram lidas; teste local de constraint foi ignorado por usar SQLite. Não foram aplicadas migrations em banco remoto.
- Execuções CI remotas referem-se aos SHAs e horários listados acima; o branch local de docs não tem necessariamente alteração de runtime.

## Próxima sequência recomendada

1. Executar a revisão manual de teclado/leitor de tela e dos fluxos principais nas views restantes (AUD-05); registrar achados sem declarar conformidade WCAG sem auditoria completa.
2. Fechar critérios de release e validar fluxos ainda pendentes no checklist em ambiente de teste isolado.
3. Só considerar release após todos os critérios obrigatórios do checklist estarem comprovados; não criar tag nem publicar release antes da autorização correspondente.
