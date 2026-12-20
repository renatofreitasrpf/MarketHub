# Plano do projeto MarketHub

## Visão do produto

O MarketHub será um sistema híbrido para supermercados: clientes fazem compras online e funcionários registram vendas presenciais. Ambos os canais usam o mesmo catálogo e controle de estoque, com pedidos, vendas e relatórios centralizados.

O projeto deve demonstrar desenvolvimento de software assistido por IA com entregas reais, revisáveis e incrementais. IA é uma ferramenta do processo de desenvolvimento, não uma funcionalidade presumida do produto. Cada mudança deve ser compreendida, testada e revisada antes de ser integrada.

## Escopo inicial acordado

- Começar com uma loja, mantendo o modelo preparado para várias lojas.
- Entregar o PDV completo em etapas, incluindo turnos de caixa e fechamento.
- Simular pagamentos online no MVP; integrar um provedor real em uma etapa posterior.
- Priorizar um MVP funcional e evoluir para uma plataforma mais completa sem concentrar todo o escopo em uma única entrega.

## Usuários e permissões

- **Cliente:** conta, perfil, endereços, catálogo, carrinho e histórico de compras.
- **Administrador:** configuração e acesso completo.
- **Gerente:** operação da loja, equipe e relatórios.
- **Estoquista:** catálogo e movimentações de estoque.
- **Atendente/caixa:** pedidos, atendimento e operação do PDV conforme a permissão.

As permissões devem ser aplicadas no servidor, não apenas escondidas na interface. O desenho deve permitir atribuir mais de uma permissão a um funcionário sem espalhar verificações de cargo por toda a aplicação.

Contas de cliente podem ser criadas pelo cadastro público, sem receber permissões de funcionário. Papéis são compostos por permissões, podem ser atribuídos por loja e só podem ser concedidos por alguém autorizado; a criação do primeiro administrador é feita pelo console local, sem credenciais padrão no repositório.

## Principais áreas funcionais

1. **Catálogo:** produtos, categorias, descrição, imagem, preço e disponibilidade.
2. **Estoque:** quantidade por loja, limites de reposição, entradas, saídas, ajustes e histórico de movimentações.
3. **Comércio online:** carrinho, entrega ou retirada, checkout, cupons, pedidos e acompanhamento.
4. **PDV:** abertura e fechamento de turno, vendas, formas de pagamento, comprovantes e conciliação de caixa.
5. **Operação:** fila de pedidos, preparação, conclusão e cancelamento.
6. **Relatórios:** vendas, faturamento, produtos mais vendidos e alertas de estoque.
7. **Auditoria:** registro de ações relevantes feitas por funcionários.

## Princípios de arquitetura

- **Monorepo:** frontend, API e documentação evoluem juntos e podem ser entregues em PRs coerentes.
- **Monólito modular no backend:** iniciar com uma API Laravel organizada por domínios; evitar microsserviços antes de haver necessidade concreta.
- **Frontend e API desacoplados:** React/TypeScript consome uma API Laravel versionada. O frontend pode ser publicado como site estático e a API/banco ficam em hospedagem externa.
- **MySQL como fonte de verdade:** preços, descontos, totais, permissões e disponibilidade são sempre validados no servidor.
- **Estoque rastreável:** registrar movimentações com origem e referência. Compras online e vendas no PDV devem atualizar o mesmo estoque sem duplicar baixas.
- **Operações atômicas:** validar disponibilidade e reservar/baixar estoque na mesma transação que cria ou confirma a operação, prevenindo venda acima do saldo em requisições concorrentes.
- **Pedidos históricos consistentes:** guardar nos itens do pedido o preço e a descrição aplicados no momento da compra, sem depender de valores atuais do catálogo.
- **Evolução segura:** o modelo inclui identificação da loja desde o início; funcionalidades multi-loja ficam para depois do fluxo de uma loja estar validado.

## Tecnologias previstas

| Área | Tecnologia |
| --- | --- |
| Interface | React, TypeScript, Tailwind CSS |
| API e regras de negócio | PHP, Laravel |
| Autenticação | Laravel Sanctum |
| Banco de dados | MySQL |
| Testes do backend | Pest ou PHPUnit |
| Testes do frontend | Ferramentas compatíveis com React/TypeScript, definidas no bootstrap |
| Ambiente local | Docker |
| Integração contínua | GitHub Actions |
| Hospedagem web | GitHub Pages |
| Hospedagem da API e banco | Provedor externo, a definir antes da publicação |

## Entregas por etapa

### Etapa 0 — Fundação

- Inicializar o repositório e registrar decisões de produto e arquitetura.
- Definir estrutura do monorepo, comandos de desenvolvimento e configuração local.
- Manter o README disponível em português e inglês.
- Preparar formatação, testes, verificações automáticas e documentação para contribuição.

### Etapa 1 — Acesso, catálogo e estoque

- Autenticação de clientes e funcionários e permissões por funcionalidade.
- Gestão de produtos e categorias.
- Quantidade por loja, ajustes, entradas, saídas e trilha de movimentações.
- Catálogo público com busca, categorias e disponibilidade.

### Etapa 2 — Compras online

- Carrinho e cálculos autoritativos no servidor.
- Checkout com validação de estoque, endereço e opção de entrega ou retirada.
- Pagamento simulado, histórico e acompanhamento de pedidos.
- Cupons com regras validadas no backend.
- Testes para concorrência de estoque, alteração indevida de preço e cancelamento.

### Etapa 3 — Operação de pedidos

- Recebimento, confirmação, preparação, conclusão e cancelamento.
- Ações permitidas por estado e permissão, com histórico de alterações.
- Alertas operacionais para pedidos pendentes e estoque baixo.

### Etapa 4 — PDV presencial

- Abrir e fechar turnos de caixa com usuário e valores registrados.
- Registrar venda presencial usando catálogo e estoque compartilhados.
- Suportar formas de pagamento e comprovantes; registrar entradas, retiradas e divergências de caixa.
- Impedir vendas sem saldo e manter trilha de auditoria para cancelamentos e ajustes.

### Etapa 5 — Relatórios e ampliação

- Indicadores de vendas, faturamento, itens mais vendidos e estoque.
- Filtros por período, loja, canal e funcionário conforme a permissão.
- Avaliar multi-loja, gateway de pagamento real e outras melhorias com base no MVP.

## Qualidade e segurança

- Testar regras de negócio no backend e interações principais no frontend.
- Cobrir autenticação, autorização, preços, cupons, estoque concorrente, transições de pedido e fechamento de caixa.
- Validar todas as entradas no servidor; não confiar em valores de preço ou total enviados pelo navegador.
- Usar transações para operações que alterem pedido e estoque.
- Não armazenar segredos no repositório; documentar variáveis de ambiente com exemplos sem credenciais.
- Manter logs de auditoria para operações administrativas e financeiras sem registrar dados sensíveis desnecessários.
- Usar verificações de formatação, testes e build na CI antes de integrar mudanças.
- Documentar configuração local, API, decisões relevantes e limitações conhecidas.

## Fluxo de desenvolvimento

- Criar branches para funcionalidades ou correções com escopo claro.
- Fazer commits pequenos o bastante para explicar uma mudança coerente, sem criar commits artificiais.
- Abrir PRs quando houver remoto configurado e a mudança estiver revisável; incluir contexto, verificações e riscos.
- Integrar trabalho apenas depois de revisar o diff e executar as verificações aplicáveis.
- Atualizar este plano quando decisões de produto ou escopo mudarem.

## Fora do MVP inicial

- Gateway de pagamento real.
- Operação multi-loja ativa.
- Aplicativo mobile nativo.
- Microsserviços.
- Automações ou recursos de IA voltados ao cliente sem requisito validado.
