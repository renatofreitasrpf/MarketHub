# Deploy da demonstração

## Topologia observada

- Frontend: GitHub Pages, workflow `.github/workflows/deploy.yml`, Node 22 e variáveis públicas de build `VITE_API_BASE_URL` e `VITE_STORE_SLUG`.
- API: Render Blueprint `render.yaml`, Dockerfile PHP 8.4/Apache, health check `/api/health`.
- Banco: PostgreSQL externo (Neon) via `DB_URL`; TLS configurado como obrigatório no Blueprint.
- CORS: `FRONTEND_ORIGINS` inclui a origem GitHub Pages declarada no YAML.

## Bootstrap e inicialização

O entrypoint Docker roda `php artisan migrate --force` em cada inicialização e deixa seed de catálogo/bootstrap condicionado a flags. O `initialDeployHook` do Blueprint executa seed e comando de bootstrap de administrador na configuração versionada. Revisar com atenção qualquer alteração nesses caminhos; credenciais devem ser removidas/geridas conforme instrução do provedor e nunca commitadas.

## Procedimento seguro

1. Configurar segredos somente no provedor: `APP_KEY`, `DB_URL` e valores de bootstrap; nunca colar em issue, chat, Git ou logs.
2. Confirmar origens CORS e URL frontend; recuperação de senha requer SMTP real e `FRONTEND_URL` HTTPS.
3. Validar migration, Docker e health em banco/serviço descartável antes de produção.
4. Revisar checks do commit candidato e plano de recuperação; não usar reset/seed destrutivo em banco existente.
5. Publicar somente com autorização explícita e depois fazer smoke test da demo.

## Limitações

Plano Free é demonstração, pode suspender/reduzir disponibilidade e não constitui SLA. Esta auditoria não inspecionou painel privado, backup, restore, métricas nem segredos do provedor. Consulte também o procedimento detalhado já presente no [README](../README.md).
