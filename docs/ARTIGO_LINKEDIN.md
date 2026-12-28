# MarketHub: do carrinho ao caixa, com IA no fluxo de desenvolvimento

Construir uma experiência de supermercado digital parece, à primeira vista,
uma questão de catálogo e carrinho. Na prática, o desafio interessante está no
que acontece por trás da tela: preço confiável, estoque consistente, autorização
por função e operações que continuam rastreáveis quando vários canais usam os
mesmos dados.

Foi esse problema que explorei no **MarketHub**, um projeto de portfólio que
reúne compra online e operação presencial em uma demonstração integrada.

## Da vitrine à operação

No lado do cliente, a aplicação oferece catálogo por loja, busca e filtros,
carrinho, entrega ou retirada, endereços salvos, histórico de pedidos e um cupom
de demonstração. No lado operacional, funcionários autorizados podem cuidar da
fila de pedidos, movimentar estoque, operar o ponto de venda (PDV), abrir e
fechar caixa e consultar relatórios.

Os canais compartilham catálogo e saldo por loja. Isso torna algumas decisões de
backend mais importantes que a própria interface:

- **A API é a fonte de verdade:** preços e totais são recalculados no servidor;
  valores enviados pelo navegador não são tratados como confiáveis.
- **Estoque faz parte da transação:** pedidos e vendas atualizam o saldo junto
  com a operação correspondente; uma tentativa de vender mais do que há
  disponível é recusada, em vez de criar saldo negativo.
- **Acesso tem contexto:** permissões podem ser limitadas à loja, e informações
  privadas de clientes não devem vazar para outros usuários.
- **Operações precisam explicar o que aconteceu:** transições de pedidos,
  movimentações e ações relevantes deixam histórico para consulta.

O projeto usa **React, TypeScript e Tailwind CSS** no frontend e **Laravel,
Sanctum e PostgreSQL** na API e nos dados hospedados. O frontend está no GitHub
Pages; a demonstração da API e do banco usa Render e Neon. Para desenvolvimento
local, a API também suporta SQLite.

## Codar com IA sem abrir mão de engenharia

Usei IA como ferramenta de apoio para decompor o trabalho, discutir alternativas,
implementar mudanças incrementais, pensar em cenários de regressão e investigar
falhas reais encontradas na integração publicada. Isso não substituiu decisões
de produto, revisão ou responsabilidade pelo resultado.

O fluxo foi deliberadamente verificável: mudanças pequenas, branches e pull
requests separados, testes e formatação na integração contínua, leitura dos
resultados e correção antes do merge. A validação também foi além do ambiente
local: conferi respostas reais da API e o conteúdo efetivamente publicado no
GitHub Pages. Quando um caso de borda apareceu — como a resposta de autenticação
sem cabeçalho `Accept` ou URLs de paginação geradas com protocolo incorreto —
ele virou correção e teste de regressão.

Para mim, esse é um uso mais interessante de IA no desenvolvimento: acelerar a
exploração e a implementação, mantendo critérios claros, revisão humana e
evidências de que o comportamento esperado continua funcionando.

## Transparência sobre o escopo

O MarketHub é uma **demonstração de portfólio**, não um supermercado pronto para
processar compras reais. O checkout e os pagamentos são simulados, não há cobrança
real e a infraestrutura gratuita pode apresentar inicialização lenta ou períodos
de indisponibilidade. Pagamentos reais, operação comercial multi-loja e uma
plataforma de hospedagem com disponibilidade e recuperação operacional adequadas
ficam como evoluções futuras — não como promessas escondidas na interface.

Essa distinção importa: uma demo pode mostrar arquitetura, fluxos e decisões
técnicas sem sugerir que já está pronta para receber dados de clientes ou dinheiro.

## Explore o projeto

- **Demonstração:** <https://renatofreitasrpf.github.io/MarketHub/>
- **Código e histórico de desenvolvimento:** <https://github.com/renatofreitasrpf/MarketHub>

Se você também está usando IA para desenvolver software, tenho curiosidade de
saber: quais práticas ajudam a manter as mudanças pequenas, revisáveis e
confiáveis?

#DesenvolvimentoDeSoftware #InteligenciaArtificial #React #TypeScript #Laravel #GitHub

## Chamada curta para compartilhar o artigo

Use este texto como publicação no feed ao compartilhar o artigo. Os links são
separados para facilitar a revisão e a edição antes de publicar:

```text
Colocar um supermercado inteiro no digital vai muito além de montar um carrinho.

No MarketHub, explorei como conectar vitrine, pedidos, estoque e ponto de venda
em uma demonstração — e como usar IA para apoiar o desenvolvimento sem abrir mão
de decisões, revisão e validação humanas.

O projeto está no GitHub e a demo está no ar. Checkout e pagamento são simulados:
não há cobrança real nem proposta de uso comercial.

Demonstração: https://renatofreitasrpf.github.io/MarketHub/
Código: https://github.com/renatofreitasrpf/MarketHub

Como você organiza o trabalho com IA para manter mudanças pequenas, revisáveis
e confiáveis?

#DesenvolvimentoDeSoftware #InteligenciaArtificial #React #TypeScript #Laravel
```
