# Regras de negócio observadas

Este documento registra comportamento encontrado no código e READMEs; não cria funcionalidades novas.

- Cliente autenticado consulta apenas os próprios pedidos e endereços. O pedido é calculado no servidor com preços da oferta ativa da loja.
- Oferta, produto, categoria e loja precisam estar ativos para compra; quantidades e valores têm precisão limitada e validadas no domínio.
- Estoque é compartilhado entre online e PDV. Cada movimento tem tipo, delta assinado, saldo resultante e pode ter ator, razão e referência.
- Pedido grava snapshots dos itens, preço, valores agregados, cupom e histórico. O pagamento atual é de demonstração, sem cobrança real.
- Cupom exige estado ativo e subtotal mínimo; desconto é calculado no servidor.
- Operação de status respeita transições permitidas. Cancelamento permitido reverte estoque e marca o pagamento simulado como reembolsado.
- PDV exige turno aberto do caixa; dinheiro valida recebido/troco. Métodos são demonstrativos, não adquirência bancária.
- Permissões são validadas na API e podem ser globais ou limitadas à loja. Cadastro público não atribui papel de funcionário.
- Relatórios e trilha de atividade são limitados à loja autorizada; eventos de auditoria evitam registrar credenciais/endereço em metadata.
- Endereço padrão ativo é único por cliente via índice parcial PostgreSQL, além da lógica de aplicação.

## Fora do contrato atual

Gateway de pagamento, liquidação, entrega logística, tributação, marketplace, operação multi-loja comercial e garantia de SLA não estão implementados conforme o escopo de demonstração. Consulte [PLANO_DO_PROJETO.md](./PLANO_DO_PROJETO.md).
