# Segurança e privacidade

## Controles observados

- Laravel Sanctum para tokens; token do browser fica em memória segundo documentação e integração.
- Middleware/Gate verificam permissões no servidor, incluindo escopo de loja; rotas privadas exigem autenticação.
- Login, cadastro e recuperação têm rate limits configurados.
- Validação server-side, operações de dinheiro em inteiros de centavos, transações/bloqueios em operações críticas e constraints PostgreSQL.
- Reset de senha exige token, confirmação e senha mínima; revoga tokens após redefinição. Em produção, mailer inseguro e URL sem HTTPS tornam a recuperação indisponível.
- CORS usa lista de origens configurável; `APP_DEBUG=false` consta no Blueprint.
- README declara demo: não armazenar dados reais de clientes.

## Limites e trabalho pendente

- Esta leitura estática não é pentest, auditoria de dependências, varredura certificada de segredos, revisão legal/LGPD ou verificação de controles reais no Render/Neon.
- Não há evidência auditada nesta sessão de backup/restauração, retenção, monitoramento, alertas, rotação de credenciais ou resposta a incidentes.
- A demo não deve receber credenciais ou dados pessoais reais; variáveis privadas devem existir só no provedor e nunca em Git/logs.
- Validar política de origem confiável de proxy conforme topologia efetiva do Render antes de qualquer mudança; não relaxar segurança para contornar erro.
- Não executar migrations destrutivas, reset ou seed em banco de produção. Usar PostgreSQL descartável/staging.
- Verificar dependências vulneráveis, cabeçalhos e fluxos de autorização como trabalho próprio antes de alegar readiness comercial.

## Referências

Achados e severidades estão em [AUDITORIA.md](./AUDITORIA.md). Configuração de implantação está em [DEPLOY.md](./DEPLOY.md).
