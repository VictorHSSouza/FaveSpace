# Arquitetura

FaveSpace é uma rede social de gostos pessoais. Anime é o primeiro domínio. Jogos e outros interesses são expansão futura. O primeiro cliente é web, seguido de app e, futuramente, consumo externo de endpoints selecionados.

- **API — `apps/api`**. Laravel/PHP, Eloquent, PostgreSQL, Sanctum e permissões por papel. Controllers recebem a requisição, Form Requests validam, serviços e escopos concentram regras, Resources definem a saída. Consulte [OpenAPI](../apps/api/openapi.json) para o contrato e [README da API](../apps/api/README.md) para setup, Postman, testes e runbook.
- **Web — `apps/web` na branch `frontend`**. SPA Vue 3, TypeScript, Vue Router, Vite e Tailwind. Separe componentes de apresentação e integração com a API conforme a árvore da branch ativa. Consulte `apps/web/README.md`, `package.json` e `DEPLOYMENT.md` nessa branch.
- **Sessões**. Web usa cookies/CSRF do Sanctum, preferencialmente sob a mesma origem do proxy. Bearer atende outros clientes. E-mails de conta são enfileirados: verificação pelo link assinado da API e recuperação pela rota correspondente no frontend.
- **Catálogo**. Leia o catálogo local, com importação por adapters e worker da fila database. O provider ativo restringe resultados. A execução de importação registra estado e cursor em `import_runs`; jobs processam páginas sem gastar tentativas pelo avanço normal.
- **CI**. `.github/workflows/api.yml` (PHPUnit em SQLite e PostgreSQL, Pint, auditoria Composer e smoke Docker) e `web.yml` (auditoria npm, Prettier, ESLint, vue-tsc, Vitest, smoke do container e Playwright com SQLite isolado). Dependabot abre PRs semanais.
- **Homologação**. API, PHP, worker e scheduler em Docker com PostgreSQL exclusivo. O frontend encaminha HTTP para `api:8080` na rede externa `favespace-test`. Redis guarda o cache e o limitador de pedidos; sessões e fila ficam no PostgreSQL. Mailpit atende SMTP de teste. O README da API e o DEPLOYMENT da web são as fontes dos comandos de operação.
