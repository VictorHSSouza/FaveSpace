# FaveSpace Web

SPA em Vue 3 e TypeScript, integrada à API Laravel de `../api`. Usa Vue Router, TanStack Query, Axios, Tailwind CSS, Vitest e Playwright.

## Desenvolvimento

Use Node 24 e npm. Na pasta `apps/web`:

```sh
npm ci
cp .env.example .env
npm run dev
```

O site abre em `http://localhost:3000`. O proxy do Vite encaminha `/api` e `/sanctum` para `http://127.0.0.1:8000`. Inicie o Laravel separadamente em `apps/api`, com migrations e seeders aplicados conforme o README da API. Use o mesmo hostname no navegador ao autenticar; `localhost` e `127.0.0.1` têm cookies diferentes.

`VITE_DEV_API_TARGET` altera apenas o destino do proxy de desenvolvimento. `VITE_API_ORIGIN`, vazio por padrão, permite apontar o navegador diretamente para uma API. Neste caso, configure CORS com credenciais, os domínios stateful do Sanctum e os cookies para o domínio real. Variáveis `VITE_` são públicas e não devem conter segredos.

O cliente usa sessões e cookies, com inicialização de CSRF e recuperação única de uma resposta 419. Não armazena tokens Bearer no navegador. O usuário é restaurado em `/api/v1/user`; o cache é descartado no logout. Dados de produto vêm da API, sem catálogo de demonstração ou modo de login simulado na aplicação.

## Verificações

```sh
npm run lint
npm run typecheck
npm test
npm run build
```

Para os testes de navegador, instale as dependências PHP da API, copie sua `.env.example` para `.env` e gere uma chave local. Não use configuração de produção. Em seguida:

```sh
npx playwright install chromium
npm run test:e2e
```

O Playwright inicia Laravel e Vite em ambiente isolado. Deixe as portas 3000 e 8000 livres antes da execução. Reutilizar servidores exige `FAVESPACE_E2E_REUSE_SERVER=1` e uma API já configurada para o banco exclusivo dos testes. O setup recria **somente** `apps/api/database/browser-tests.sqlite`, um banco exclusivo dos testes. Não use esse arquivo como banco de desenvolvimento. `tests/Fixtures/browser.php` recusa execução sem `FAVESPACE_E2E=1` e fora de ambiente local/testing. As contas e o catálogo sintéticos existem somente nesse banco. Os testes exercitam cookies, CSRF, sessão, listas, reviews, follow e navegação mobile com a API real.

Para reutilizar um Chromium já instalado, informe `PLAYWRIGHT_CHROMIUM_EXECUTABLE_PATH`. Os resultados e traces ficam em `test-results` e `playwright-report`, ignorados pelo Git. O workflow `Web` executa build, lint, tipos, testes unitários e de navegador; o workflow da API continua separado.

## Produção

```sh
npm ci
npm run build
```

Publique o conteúdo de `dist` em um servidor estático. Configure fallback de rotas para `index.html`, preservando arquivos existentes. Se site e API compartilharem origem, encaminhe `/api` e `/sanctum` ao Laravel antes desse fallback. Em subdomínios, use o mesmo domínio principal e configure os cookies/CORS do Sanctum. O proxy do Vite não faz parte do build de produção.

A API deve estar na mesma versão desta entrega: a interface usa os novos status de lista, reviews por franquia, estado de follow e identificadores de review no feed. Cadastro e recuperação também dependem da configuração de e-mail e execução da fila descritas no README da API.

## Organização

`src/features` agrupa páginas, componentes e operações por funcionalidade. `src/lib` concentra HTTP, paginação, mensagens e cache. Layouts e componentes compartilhados ficam em `src/layouts` e `src/components/ui`. As páginas são carregadas sob demanda.

O MVP cobre autenticação, exploração, franquias, listas e temporadas, notas e histórico de reviews, comentários e respostas, interações, perfis, favoritos e pastas, notificações, bloqueios, configurações e moderação. As reviews pertencem às listas; o feed mostra atualizações recentes de listas seguidas. Publicações independentes, vídeos e importações administrativas não integram esta interface.
