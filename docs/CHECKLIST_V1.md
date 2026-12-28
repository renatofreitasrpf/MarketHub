# Checklist de release MarketHub V1.0.0

**Regra:** marcar concluído somente após validação reproduzível. “Pendente” não significa falha confirmada.

## Build e código

- [ ] `npm ci`, `npm run lint`, `npm test` e `npm run build` executados localmente no commit candidato.
- [ ] `composer install`, Pint, `php artisan test` com PostgreSQL e build Docker executados localmente.
- [ ] CI verde nos workflows aplicáveis ao commit candidato.
- [ ] Revisão de diff e dependências concluída; nenhum segredo incluído.

## Fluxos funcionais

- [ ] Catálogo real da API: carregamento, busca, categoria, vazio e erro de rede.
- [ ] Cadastro/login/logout e recuperação de senha com SMTP de teste; indisponibilidade e rate limit tratados.
- [ ] Checkout delivery/pickup, estoque insuficiente, cupom válido/inválido e prevenção/semântica de retry verificada.
- [ ] Histórico privado do cliente e isolamento de pedido entre contas.
- [ ] Operação de pedidos: transições válidas/inválidas, cancelamento e reposição de estoque.
- [ ] Estoque: entradas, perdas/ajustes, baixo estoque e concorrência.
- [ ] PDV/caixa: turno, dinheiro/troco, pagamentos demonstrativos, movimentação, fechamento e retry.
- [ ] Papéis e escopo de loja testados para usuário autorizado e não autorizado.
- [ ] Relatórios e atividade conferidos contra dados de teste.

## UX, acessibilidade e operação

- [ ] Teclado, foco, rótulos, mensagens e contraste revisados nas views principais.
- [ ] Larguras 320, 360, 390, 768, 1280 e 2560 verificadas sem overflow funcional.
- [ ] Estados loading/empty/error/success revisados e sem dados fictícios de fallback.
- [ ] Política de demo (sem pagamentos reais/sem dados reais) visível.
- [ ] Migração e health check verificados em PostgreSQL descartável/staging; sem alteração destrutiva em produção.
- [ ] Backups, limitações do plano e passos de recuperação explicitados.
- [ ] README, auditoria, roadmap e limitações atualizados para o commit candidato.

## Publicação

- [ ] Tag `v1.0.0` e notas de release preparadas, sem criar/publicar antes de autorização.
- [ ] Smoke test da URL pública concluído após deploy autorizado.
- [ ] Nenhum item obrigatório pendente ou marcado como validado sem evidência.
