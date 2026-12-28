# Decisões técnicas registradas

| Decisão | Motivo/evidência | Limite/revisão |
| --- | --- | --- |
| Monólito Laravel + SPA React em monorepo | Stack e organização existentes; API e UI evoluem juntas | Sem necessidade comprovada de microsserviços |
| API como fonte autoritativa de preço, estoque e autorização | Serviços de pedido/PDV e middleware validam no servidor | Revalidar ao adicionar novos canais |
| Dinheiro representado como string decimal na API e centavos inteiros no domínio | `Money` evita float binário no cálculo | Documentar arredondamento quando surgir regra comercial adicional |
| Estoque com ledger e saldo transacional | `InventoryService` grava movimento e saldo sob lock | Requer testes de concorrência/retry reproduzíveis |
| PostgreSQL em CI/hospedagem e SQLite documentado localmente | Workflow API e README | Constraints específicas de PostgreSQL exigem validação no engine real |
| Sanctum bearer token mantido em memória no frontend | Reduz persistência do token em storage do browser | Re-login ao recarregar; não é sessão compartilhada entre abas |
| Pagamento permanece simulado | Escopo atual de demonstração e ausência de adquirente/webhooks | Não apresentar como cobrança real |
| Deploy em Pages + Render + Neon | Demonstra stack e integração com plano gratuito | Sem SLA; dados reais e garantias comerciais fora do escopo |
| Entrega incremental por branches/PRs pequenos | Histórico e política documentada no plano | Commits atribuídos ao mantenedor; sem trailer de coautoria de IA |

Esta tabela registra decisões observadas, não autoriza mudança de arquitetura. O plano de produto fica em [PLANO_DO_PROJETO.md](./PLANO_DO_PROJETO.md); limitações e findings em [AUDITORIA.md](./AUDITORIA.md).
