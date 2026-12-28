# Roadmap MarketHub V1.0.0

Roadmap de qualidade para a demonstração existente; não é promessa de plataforma comercial. Escopo e arquitetura de produto estão em [PLANO_DO_PROJETO.md](./PLANO_DO_PROJETO.md). Situação e evidências da auditoria inicial estão em [AUDITORIA.md](./AUDITORIA.md).

| Ordem | Frente | Prioridade | Dependências | Saída/critério | Status |
| --- | --- | --- | --- | --- | --- |
| 0 | Auditoria e backlog | P1 | Nenhuma | Evidências, limitações e critérios registrados | Concluída; PR #51 aberto |
| 1 | Reproduzir validações localmente | P1 | PostgreSQL isolado e Docker | Lint/test/build/Pint/PHPUnit/Docker com resultados reais | Parcial: Web e API/SQLite passaram; PostgreSQL/Docker pendentes |
| 2 | Hardening de CI PHP | P2 | Escopo `workflow` na credencial GitHub | Formatação PHP completa verificada pelo workflow | Commit local `e824514`; push bloqueado por escopo ausente |
| 3 | Regressão dos fluxos críticos | P2 | Ambiente descartável | Catálogo, conta, checkout, pedidos, estoque e PDV validados | Testes unitários/feature e componente passaram; E2E pendente |
| 4 | Idempotência/retry | P2 | CI PostgreSQL 17 | Retry com mesma chave não duplica operação; carga divergente retorna conflito | Implementado no PR #52; workflows remotos em validação |
| 5 | Acessibilidade e responsividade | P2 | Roteiro por tela | Findings priorizados, teclado e breakpoints críticos verificados | Pendente |
| 6 | Operação de demo e release | P2 | Checks anteriores | Deploy/rollback documentados e checklist V1 atendida | Pendente |

## Critérios de priorização

- **P0:** exploração/comprometimento, perda de dados ou indisponibilidade crítica demonstrada.
- **P1:** fluxo essencial quebrado, exposição relevante ou impossibilidade de release; requer correção imediata antes de avançar.
- **P2:** confiabilidade, UX, cobertura, manutenção e qualidade importantes, sem evidência de incidente P0.
- **P3:** melhoria não bloqueadora ou refinamento.

Trabalhar uma frente por branch/PR, mantendo diffs pequenos, sem autoria compartilhada em commits e sem push/merge/deploy/release não autorizados.
