# Roadmap MarketHub V1.0.0

Roadmap de qualidade para a demonstração existente; não é promessa de plataforma comercial. Escopo e arquitetura de produto estão em [PLANO_DO_PROJETO.md](./PLANO_DO_PROJETO.md). Situação e evidências da auditoria inicial estão em [AUDITORIA.md](./AUDITORIA.md).

| Ordem | Frente | Prioridade | Dependências | Saída/critério | Status |
| --- | --- | --- | --- | --- | --- |
| 0 | Auditoria e backlog | P1 | Nenhuma | Evidências, limitações e critérios registrados | Concluída; PR #51 integrado |
| 1 | Reproduzir validações localmente | P2 | PostgreSQL isolado e Docker, se disponíveis | Lint/test/build/Pint/PHPUnit/Docker com resultados reais | Parcial localmente; CI do PR #55 validou PostgreSQL 17, Pint e Docker |
| 2 | Hardening de CI PHP | P2 | Nenhuma | Formatação PHP completa verificada pelo workflow | Concluída no PR #55; run `52305957514` passou |
| 3 | Regressão dos fluxos críticos | P2 | Demo publicada e API real | Catálogo e sacola validados em Chromium, Firefox e WebKit; demais jornadas continuam cobertas por testes de componente/feature | Concluída no escopo atual: PR #53 integrado; workflow pós-deploy passou 6/6 |
| 4 | Idempotência/retry | P2 | CI PostgreSQL 17 | Retry com mesma chave não duplica operação; carga divergente retorna conflito | PR #52 integrado; testes API e build passaram no CI |
| 5 | Acessibilidade e responsividade | P2 | Roteiro por tela | Findings priorizados, teclado e breakpoints críticos verificados | Parcial: skip link, transição vitrine/painel, layout do acesso ao painel e entrada anônima/retorno do checkout passaram E2E pós-deploy (21/21 em Chromium, Firefox e WebKit); checkout anônimo e limites dos seus controles validados em 305, 320, 360, 390 e 768 px (PRs #71/#73); checkout autenticado, leitor de tela e demais views/estados pendentes |
| 6 | Operação de demo e release | P2 | Checks anteriores | Deploy/rollback documentados e checklist V1 atendida | Pendente |

## Critérios de priorização

- **P0:** exploração/comprometimento, perda de dados ou indisponibilidade crítica demonstrada.
- **P1:** fluxo essencial quebrado, exposição relevante ou impossibilidade de release; requer correção imediata antes de avançar.
- **P2:** confiabilidade, UX, cobertura, manutenção e qualidade importantes, sem evidência de incidente P0.
- **P3:** melhoria não bloqueadora ou refinamento.

Trabalhar uma frente por branch/PR, mantendo diffs pequenos e sem autoria compartilhada em commits. Push/merge/deploy/release seguem a autorização dada para cada tipo de ação.
