# Auditoria técnica MarketHub — Fase 0

**Data:** 2026-12-28

**Escopo:** estado versionado do repositório no commit `a0ae343` (`docs/readme-ci-badges`), comparação com `origin/main` `7eebc92`, inspeção de documentação, manifests, rotas, serviços, modelos, migrations, testes, CI e deploy.
**Modo:** leitura e registro; nenhuma alteração de aplicação, banco remoto, release ou deploy.

## Resumo executivo

O MarketHub já é uma demonstração full-stack funcional por áreas, não um CRUD vazio: catálogo conectado à API, autenticação Sanctum, recuperação de senha, endereços, pedidos online com pagamento simulado, operação de pedidos, estoque, PDV/caixa, relatórios e trilha de atividades. Há boa separação entre controllers, serviços, recursos, enums e value objects; operações críticas usam transações e bloqueio de linhas. O escopo publicado declara explicitamente que não é produção comercial e não deve receber dados reais.

**Nenhum P0 foi demonstrado nesta auditoria estática.** Isso não equivale a certificação de segurança nem substitui execução local. Node, npm, PHP, Composer e Docker não foram encontrados no PATH desta sessão; `apps/web/node_modules` e `apps/api/vendor` não existem. Portanto lint, build e testes locais não foram executados.

## Evidências verificadas

- Web: `apps/web/package.json` declara React 19, TypeScript 7, Vite 8, Tailwind 4, Vitest 5 e oxlint; scripts de build (`tsc -b && vite build`), lint e teste. Há lockfile npm.
- API: `apps/api/composer.json` declara PHP `^8.3`, Laravel `^13.17`, Sanctum `^4.0` e PHPUnit `^12.5`; o lockfile contém Laravel `v13.48.0` e Sanctum `v4.5.0`.
- Persistência: 17 migrations, com domínios de usuários, catálogo, loja/ofertas, estoque, permissões, pedidos/histórico, PDV/caixa, auditoria, endereços e cupons; existem constraints PostgreSQL e índice parcial de endereço padrão.
- Rotas: endpoints de health, auth/perfil/endereços, catálogo público e administrativo, ofertas por loja, pedidos do cliente e operação, estoque, equipe/papéis, caixa/PDV, relatórios e atividade.
- Testes declarados: 13 arquivos Feature e 2 Unit PHP; 8 arquivos de teste web. Inspeção textual contou 99 declarações/testes PHP e 46 declarações web no padrão pesquisado; contagem não mede cobertura nem qualidade.
- CI: workflow API usa PHP 8.4 e PostgreSQL 17, executa Pint em cinco caminhos explicitamente listados, testes e build Docker. Workflow web usa Node 22, `npm ci`, lint, Vitest e build antes de Pages.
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
| UI responsiva e acessibilidade | Parcialmente implementada; conformidade não validada | Há labels/roles e layouts responsivos; faltam execução sistemática em breakpoints, teclado, leitor de tela, contraste e WCAG 2.2 AA. |
| E2E e browser matrix | Ausente no repositório inspecionado | Vitest/Testing Library cobre componentes/fluxos isolados; Playwright/Cypress e relatório de E2E não foram identificados. |
| Segurança operacional, backups e observabilidade | Parcial/não validada | Controles de aplicação e limites de demo documentados; configuração real de host, backup, retenção, alertas e resposta a incidente não foi auditada. |
| Produção comercial | Fora do escopo declarado | Sem pagamentos reais, SLA, multi-loja comercial, dados reais ou garantias de disponibilidade. |

## Backlog priorizado

Cada item contém evidência, arquivos, impacto, dependências, proposta, aceite, testes e status conforme solicitado. “Não iniciado” significa backlog, não defeito confirmado.

### AUD-01 — Execução local reproduzível (P1, não iniciado)

- **Descrição/evidência:** ambiente desta sessão não tem Node/npm/PHP/Composer/Docker no PATH; diretórios de dependências ausentes. Nenhum resultado local é conhecido.
- **Arquivos:** manifests/lockfiles em `apps/web/` e `apps/api/`; `README.md`; workflows.
- **Impacto:** não foi possível validar o checkout exato antes de avançar.
- **Dependências:** toolchain compatível disponível em ambiente isolado.
- **Solução:** instalar dependências usando lockfiles no ambiente apropriado; registrar comandos, versões e saídas reais; não atualizar dependências.
- **Aceite/testes:** npm ci + lint/test/build; Composer install + Pint + PHPUnit/PostgreSQL + Docker build; resultados anexados sem segredos.

### AUD-02 — Cobertura de formatação PHP incompleta no CI (P2, não iniciado)

- **Descrição/evidência:** `api-tests.yml` invoca Pint `--test` com cinco caminhos fixos, não todo `apps/api/app`, migrations e testes.
- **Arquivos:** `.github/workflows/api-tests.yml`.
- **Impacto:** novos arquivos PHP podem escapar da verificação de estilo.
- **Dependências:** escolher escopo alinhado ao padrão e custo de CI.
- **Solução:** avaliar Pint sobre árvore PHP completa (ou estratégia explícita equivalente) em branch própria.
- **Aceite/testes:** CI detecta formatação em arquivo PHP não listado e passa para o estado atual.

### AUD-03 — Repetição de submissões de compra/venda (P2, risco a validar; não iniciado)

- **Descrição/evidência:** serviços de pedido e PDV registram transações; não foi identificada chave de idempotência nos contratos/serviços inspecionados. UI desabilita submissão enquanto envia em fluxos conhecidos, mas isso não cobre retry de rede ou repetição externa.
- **Arquivos:** `OrderService.php`, `PosSaleService.php`, controllers de pedido/PDV, `OnlineCheckout.tsx` e dashboard POS.
- **Impacto:** retries podem produzir pedido/venda duplicados embora o saldo seja serializado.
- **Dependências:** definir semântica de retry compatível com a demo e constraints existentes; sem gateway real.
- **Solução:** primeiro reproduzir e avaliar; se risco confirmado, desenhar idempotência por operação sem mudar fluxo silenciosamente.
- **Aceite/testes:** mesma chave/requisição repetida resulta em uma operação; chaves diferentes continuam independentes; concorrência e rollback cobertos.

### AUD-04 — E2E e regressão cross-browser ausentes (P2, não iniciado)

- **Descrição/evidência:** testes encontrados são Vitest/Testing Library e PHPUnit; não foi localizado runner E2E.
- **Arquivos:** `apps/web/package.json`, `apps/web/src/**/*.test.tsx`, workflows.
- **Impacto:** integração real entre UI, API, auth e navegação não é verificada de ponta a ponta.
- **Dependências:** ambiente de teste isolado e decisão de runner; evitar dependência sem necessidade.
- **Solução:** priorizar poucos fluxos críticos e avaliar ferramenta compatível com CI existente.
- **Aceite/testes:** catálogo → login → pedido, operação/estoque e PDV executados contra API descartável, sem dados de produção.

### AUD-05 — Acessibilidade WCAG 2.2 AA não validada (P2, não iniciado)

- **Descrição/evidência:** marcação acessível existe em partes; não há relatório automatizado/manual de todas as views nem evidência de teclado/leitor de tela/contraste.
- **Arquivos:** `apps/web/src/App.tsx`, `apps/web/src/features/**`, `apps/web/src/index.css`.
- **Impacto:** barreiras de uso podem persistir em loja, carrinho, checkout e painéis.
- **Dependências:** roteiro e ferramenta de auditoria; critérios WCAG alinhados ao escopo.
- **Solução:** revisar fluxo crítico com teclado, foco, nomes acessíveis, mensagens e contraste; corrigir findings verificáveis.
- **Aceite/testes:** relatório por view, nenhum bloqueador crítico conhecido, validação manual de teclado e testes automatizados relevantes.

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

## Riscos e não conclusões

- Não foi feito scan certificado de segredo/histórico, pentest, threat modeling formal nem auditoria de ambiente remoto. A presença de `.env.example` e ausência de `.env` rastreado não provam que nenhum segredo já tenha sido exposto.
- Não se afirma conformidade legal/LGPD, WCAG, segurança de produção, cobertura total ou disponibilidade.
- O cadastro é público e pedidos usam identidade autenticada; validação/escopo foram inspecionados estaticamente, mas ataques automatizados não foram executados.
- A migration/index parcial e constraints PostgreSQL foram lidas, não aplicadas em banco nesta sessão.
- Execuções CI remotas referem-se aos SHAs e horários listados acima; o branch local de docs não tem necessariamente alteração de runtime.

## Próxima sequência recomendada

1. Resolver AUD-01 em ambiente com toolchain, gravando resultados exatos.
2. Fechar critérios de release e executar regressão manual/E2E da demo.
3. Tratar AUD-02 e findings confirmados de idempotência e acessibilidade em branches pequenas, sem misturar domínios.
4. Só considerar release após todos os critérios obrigatórios do checklist estarem comprovados; publicar exige autorização separada conforme regras do projeto.
