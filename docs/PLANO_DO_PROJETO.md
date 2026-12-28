# Plano do projeto MarketHub

## Visão do produto

O MarketHub é uma demonstração de plataforma híbrida para supermercados. Clientes podem consultar o catálogo, montar pedidos online e acompanhar compras; funcionários operam pedidos, estoque e vendas presenciais. Os canais compartilham catálogo e saldo por loja, enquanto a API mantém as regras de negócio e autorização.

O repositório também demonstra desenvolvimento de software assistido por IA por meio de mudanças pequenas, revisáveis e verificadas. IA é ferramenta do processo, não funcionalidade presumida do produto. Decisões, responsabilidade e validação permanecem com o mantenedor.

## Estado atual

O escopo principal de demonstração está implementado e publicado: catálogo, contas e permissões, estoque, checkout e histórico de pedidos, cupom de demonstração, fila operacional, PDV, relatórios e trilha de atividades. O frontend estático é publicado no GitHub Pages; a API e o PostgreSQL usam Render e Neon. A demonstração usa pagamentos simulados e infraestrutura gratuita, portanto não representa um sistema de produção com disponibilidade garantida nem deve armazenar dados reais de clientes.

| Área | Estado | Observações |
| --- | --- | --- |
| Fundação, autenticação e autorização | Implementado | Cadastro de cliente, Sanctum, papéis e permissões compostas/limitadas à loja. |
| Catálogo e estoque | Implementado | Ofertas por loja, saldo, movimentações rastreáveis e limites de reposição. |
| Compra online | Implementado para demonstração | Entrega/retirada, endereço salvo ou manual, histórico, cupom `MARKETHUB10` e pagamento simulado. |
| Operação de pedidos | Implementado | Fila, transições permitidas, histórico e cancelamento antes da preparação. |
| PDV e caixa | Implementado | Turnos, movimentos de caixa, formas de pagamento, venda e conciliação. |
| Relatórios e auditoria | Implementado | Consultas limitadas à loja e trilha de ações operacionais. |
| Produção comercial | Fora do escopo atual | Pagamento real, operação multi-loja ativa, SLA e tratamento de dados reais exigem trabalho próprio. |

## Usuários e permissões

- **Cliente:** conta, perfil, endereços privados, catálogo e histórico de compras.
- **Administrador:** configuração e acesso administrativo autorizado.
- **Gerente:** operação da loja, equipe e relatórios conforme permissões.
- **Estoquista:** catálogo e movimentações de estoque conforme permissões.
- **Atendente/caixa:** pedidos, atendimento e PDV conforme permissões.

As permissões são aplicadas no servidor, não apenas ocultadas na interface. Papéis são compostos por permissões, podem ser limitados a uma loja e só podem ser concedidos por uma pessoa autorizada. O cadastro público cria contas de cliente sem permissões de funcionário. A criação do primeiro administrador exige configuração explícita; credenciais padrão não são armazenadas no repositório.

## Arquitetura e tecnologias adotadas

- **Monorepo:** frontend, API, automações e documentação evoluem juntos.
- **Backend:** monólito modular em Laravel; evitar microsserviços sem necessidade concreta.
- **Frontend:** React e TypeScript; consome API versionada e pode ser publicado como site estático.
- **Persistência:** SQLite para desenvolvimento local; PostgreSQL no workflow de CI e na demonstração hospedada.
- **Autenticação:** Laravel Sanctum. Tokens do cliente permanecem em memória no navegador.
- **Qualidade:** PHPUnit/Pest no backend, testes do frontend, lint/build e GitHub Actions.
- **Hospedagem da demonstração:** GitHub Pages, Render e Neon; serviços gratuitos podem suspender ou reduzir disponibilidade.

## Domínios funcionais

1. **Catálogo:** produtos e categorias compartilhados; preço e disponibilidade por oferta de loja.
2. **Estoque:** saldos por oferta, recebimentos, vendas, perdas, ajustes e histórico append-only.
3. **Comércio online:** carrinho, entrega ou retirada, checkout autoritativo, cupom, pedido e acompanhamento.
4. **PDV:** turno de caixa, venda presencial, formas de pagamento e conciliação.
5. **Operação:** fila de pedidos, transições, cancelamento e histórico.
6. **Relatórios:** vendas, produtos mais vendidos e alertas de estoque com escopo de loja.
7. **Auditoria:** registro de ações relevantes de funcionários sem copiar dados sensíveis desnecessários.

## Princípios de qualidade e segurança

- Validar entrada, autorização, preços, descontos, totais e disponibilidade no servidor; nunca confiar nos valores calculados pelo navegador.
- Usar transações e bloqueios para mudanças relacionadas a estoque, pedidos, caixa e dados concorrentes.
- Guardar snapshots de preço e descrição nos itens históricos do pedido.
- Manter dados de clientes isolados por proprietário e dados operacionais limitados à loja autorizada.
- Não armazenar segredos no Git; fornecer apenas valores de exemplo não sensíveis.
- Testar autenticação, autorização, dinheiro, cupons, concorrência, transições e fechamento de caixa.
- Exigir formatação, testes e build aplicáveis na CI antes de integrar mudanças.
- Documentar configuração, contratos, limitações conhecidas e decisões relevantes.

## Evolução futura

Estas frentes não são promessa de produção nem bloqueiam a demonstração atual; devem ser avaliadas e planejadas separadamente:

- Integração de pagamento real, incluindo idempotência, webhooks, reconciliação e tratamento de falhas.
- Operação multi-loja efetiva e revisão de isolamento/relatórios para cada contexto.
- Hospedagem com disponibilidade, backup, monitoramento e política de dados compatíveis com uso comercial.
- Melhorias de acessibilidade, observabilidade, desempenho e experiência conforme evidências de uso.

## Fluxo de desenvolvimento

- Criar branches com escopo claro e commits coerentes, atribuídos ao mantenedor, sem trailers de coautoria de IA.
- Abrir PRs com contexto, verificações e limitações; revisar o diff antes de integrar.
- Integrar somente após os checks aplicáveis passarem, salvo exceção documentada.
- Atualizar este plano quando o escopo ou o estado real do produto mudar.
