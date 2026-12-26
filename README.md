# MarketHub

[Read in English](README.en.md).

MarketHub é uma plataforma híbrida para supermercados, com compras online e vendas presenciais usando catálogo, estoque e operações compartilhados.

A IA é usada como ferramenta de apoio no planejamento, implementação, documentação, revisão e testes. As decisões técnicas, validação e responsabilidade pelo código são do autor.

[Acessar demonstração](https://renatofreitasrpf.github.io/MarketHub/).

A primeira versão atenderá uma loja, mas o domínio será preparado para suportar outras. A entrega será incremental: catálogo e estoque primeiro, depois pedidos online, PDV completo e relatórios operacionais.

## Tecnologias previstas

- **Web:** React, TypeScript e Tailwind CSS
- **API:** PHP e Laravel, com Laravel Sanctum para autenticação
- **Dados:** PostgreSQL no Neon para hospedagem; SQLite para desenvolvimento local
- **Qualidade:** Pest ou PHPUnit para a API, testes do frontend e GitHub Actions
- **Desenvolvimento local:** Docker
- **Hospedagem:** frontend estático no GitHub Pages; API e banco hospedados separadamente

## Plano do projeto

Consulte [docs/PLANO_DO_PROJETO.md](docs/PLANO_DO_PROJETO.md) para ver o escopo do produto, os princípios de arquitetura, as etapas e as metas de qualidade.

## Desenvolvimento local

```powershell
cd apps/web
npm install
if (-not (Test-Path .env.local)) { Copy-Item .env.example .env.local }
npm run dev
```

Em outro terminal, inicie a API:

```powershell
cd apps/api
composer install
if (-not (Test-Path .env)) { Copy-Item .env.example .env }
if (-not (Test-Path database/database.sqlite)) { New-Item -ItemType File database/database.sqlite | Out-Null }
php artisan key:generate
php artisan migrate
php artisan serve
```

Para validar, execute `npm test`, `npm run lint` e `npm run build` em `apps/web`; em `apps/api`, execute `php artisan test`.

A vitrine e o painel da loja usam a URL configurada em `VITE_API_BASE_URL`. Clientes podem criar conta ou entrar, escolher entrega ou retirada e confirmar pedidos; a API valida estoque e calcula os preços e o total. Para entrega, o checkout pode usar o endereço padrão salvo ou permitir digitar outro endereço. O checkout demonstra o cupom percentual `MARKETHUB10`, com 10% de desconto e subtotal mínimo de R$ 50,00. Clientes autenticados também podem atualizar o nome e cadastrar uma agenda privada de endereços de entrega. O pagamento é simulado, sem cobrança real. Para o GitHub Pages, configure as variáveis de repositório `VITE_API_BASE_URL` e `VITE_STORE_SLUG`; na API, inclua a origem do site em `FRONTEND_ORIGINS`. Os tokens ficam somente na memória do navegador. A recuperação de senha usa links de uso único por e-mail; para habilitá-la no Render, configure `FRONTEND_URL` e um provedor SMTP real.

## Status

A vitrine usa o catálogo da API; o checkout online simulado, o histórico de pedidos do cliente, a recuperação de senha por e-mail e a fila operacional da loja estão disponíveis. A recuperação só envia links quando um provedor de e-mail real está configurado; em produção, o sistema bloqueia o mailer de log para não expor tokens nos logs. Funcionários podem filtrar pedidos por status, consultar itens e histórico, e solicitar transições permitidas pela API; o dashboard de pedidos funciona separadamente dos relatórios. O painel operacional também permite registrar entradas de estoque com histórico de movimentações. O backend mantém autorização e transições como fonte de verdade. O backend usa SQLite localmente; a API está no Render Free + Neon Free e a vitrine está publicada no GitHub Pages.

## Publicar a API (Render + Neon)

O arquivo `render.yaml` configura a API Laravel em Docker no plano Free do Render,
com PostgreSQL externo, health check e execução das migrações na inicialização.
O container usa o `PORT` fornecido pelo Render, grava logs em `stderr` e não
depende de arquivos persistentes locais.

1. Este ambiente gratuito deve ser tratado como demonstração/staging, não como
   produção: use somente dados fictícios e não armazene dados reais de clientes.
2. Crie um projeto PostgreSQL no plano Free do Neon, de preferência na mesma
   região do serviço Render, e copie a connection string com `sslmode=require`.
3. No Render, crie um Blueprint conectado a este repositório e selecione
   `render.yaml`. Informe a connection string do Neon no campo secreto `DB_URL`
   e os segredos `MARKETHUB_BOOTSTRAP_ADMIN_NAME`,
   `MARKETHUB_BOOTSTRAP_ADMIN_EMAIL` e `MARKETHUB_BOOTSTRAP_ADMIN_PASSWORD`;
   gere um `APP_KEY` Laravel executando `php artisan key:generate --show` em
   `apps/api` e informe-o no campo secreto correspondente. Nunca coloque esses
   valores no Git.
4. O primeiro deploy executa as migrações e um hook inicial que semeia catálogo/
   permissões de demonstração e cria o administrador. Depois que o hook concluir
   com sucesso, remova essas três variáveis de bootstrap do Render.
   Se uma loja já existente retornar erro de loja inexistente no catálogo, defina
   `MARKETHUB_SEED_CATALOG=true` nas variáveis do Render e aplique um deploy. O
   entrypoint executará somente o seeder idempotente do catálogo após as migrações;
   confirme a rota `/api/v1/stores/mercado-central/products` e depois defina a
   variável como `false` (ou remova-a) e aplique outro deploy. Esse modo não cria
   permissões, administrador ou estoque. O seeder inicial não cria estoque:
   registre saldo pelo painel autorizado. O plano Free não oferece Shell.
   Se não houver administrador para entrar no painel, informe no Render um nome,
   um e-mail novo (ainda não cadastrado) e uma senha de pelo menos 12 caracteres
   nas variáveis `MARKETHUB_BOOTSTRAP_ADMIN_*`; defina
   `MARKETHUB_BOOTSTRAP_ADMIN_ON_START=true` e aplique um deploy. Após confirmar
   que o painel aceita a conta, defina o sinalizador como `false` (ou remova-o)
   e remova as três variáveis de bootstrap.
5. Após o deploy, confirme `https://<servico>.onrender.com/api/health` e configure
   `APP_URL` com a URL HTTPS real.
6. Para habilitar recuperação de senha, configure `FRONTEND_URL` com
   `https://renatofreitasrpf.github.io/MarketHub/` e informe no Render os dados de
   um provedor SMTP real: `MAIL_MAILER=smtp`, `MAIL_HOST`, `MAIL_PORT`,
   `MAIL_SCHEME`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_FROM_ADDRESS` e
   `MAIL_FROM_NAME`. Mantenha `MAIL_PASSWORD` como segredo e não use `log` ou
   `array` em produção; a API bloqueia esses mailers para evitar que links de
   redefinição apareçam nos logs. Os links expiram em 60 minutos.
7. Configure no GitHub as Actions variables `VITE_API_BASE_URL` com
   `https://<servico>.onrender.com/api/v1` e `VITE_STORE_SLUG` com
   `mercado-central`; então valide CORS, catálogo e fluxos autenticados pelo site.

Os serviços gratuitos podem suspender ou reduzir a disponibilidade: o Render
adormece após 15 minutos sem tráfego e o Neon escala o banco a zero após
inatividade. A primeira requisição pode demorar; o plano gratuito não deve ser
tratado como hospedagem de produção com disponibilidade garantida.
