# FaveSpace Web

Frontend reescrito em Vue 3 e TypeScript, com navegação social, feed de listas seguidas e reviews vinculadas a versões. Usa Vite, Vue Router, TanStack Query, Axios, Tailwind e Lucide. Conteúdo e imagens vêm da API; não há catálogo, login ou contadores simulados na aplicação.

## Desenvolvimento

Requer Node 24 e npm. Em `apps/web`:

```sh
npm ci
npm run dev
```

O Vite usa a porta 3000 e encaminha `/api` e `/sanctum` para `http://127.0.0.1:8000`. Inicie a API separadamente conforme sua documentação. `VITE_DEV_API_TARGET` muda o destino do proxy; `VITE_API_ORIGIN`, vazio por padrão, permite uma origem de API explícita. As variáveis `VITE_` são públicas. Não inclua segredos.

Site e API usam Sanctum stateful com cookies e CSRF. Use sempre o mesmo hostname no navegador: cookies de `localhost` e `127.0.0.1` são diferentes. Em acesso entre subdomínios, configure CORS com credenciais, domínios stateful e domínio/segurança dos cookies no backend.

## Verificação

```sh
npm run lint
npm run typecheck
npm test
npm run build
```

Os testes novos verificam HTTP/CSRF, sessão e redirecionamento, PATCH parcial, concorrência de versões, privacidade de perfis, feed e destinos de notificações. O protótipo e seus testes foram substituídos.

Para testar com navegador, instale as dependências PHP travadas em `apps/api` e execute em `apps/web`:

```sh
npx playwright install chromium
npm run test:e2e
```

O Playwright compila a aplicação e inicia o preview do build na porta **3079** e Laravel na **8079**, sem reutilizar servidores existentes ou depender de HMR. O ambiente não precisa copiar `.env` nem gerar chave da aplicação: usa chave exclusiva de teste, provider `jikan` e e-mail em memória.

Antes de cada teste, o setup valida o caminho absoluto e recria **somente** `apps/web/test-results/favespace_integration_browser.sqlite`. Ele chama o seeder existente `FrontendIntegrationSeeder` em `APP_ENV=testing`; o servidor usa `APP_ENV=local` para exercitar CSRF real. Não utilize esse arquivo como banco de desenvolvimento. Nenhuma migration é aplicada ao banco da aplicação.

`PLAYWRIGHT_CHROMIUM_EXECUTABLE_PATH` permite um Chromium já instalado. Relatórios, traces e capturas ficam nos diretórios ignorados `playwright-report` e `test-results`. A suíte usa um worker, pois recria o mesmo banco isolado entre cenários. O CI Web executa lint, tipos, testes, build e Playwright; o workflow da API permanece independente.

## Arquitetura e comportamento

- `src/features`: páginas e operações de autenticação, catálogo, listas, reviews, feed, perfis, favoritos, notificações e moderação.
- `src/lib`: transporte HTTP, cache, aparência, formatação, mensagens e execução de ações com cooldown de 429.
- `src/components/ui` e `src/layouts`: componentes acessíveis e estrutura responsiva. Rotas carregam páginas sob demanda.
- O cache remoto não é persistido. Logout e expiração cancelam requisições e apagam cache e sessão; mudanças de relacionamento resetam dados sociais. Aparência é a única preferência persistida no navegador.
- Texto é renderizado por interpolação Vue; não usamos `v-html`. URLs de imagens aceitam HTTP/HTTPS e têm fallback.
- O catálogo conserva busca/tipo/página na URL e usa debounce de 350 ms com cancelamento. O feed pagina manualmente, deduplica IDs de lista e revalida ao retornar à página.
- O editor cria pelo POST e atualiza pelo PATCH da lista/temporada. Envia somente campos alterados, inclui `expected_review_id` quando envia texto e preserva rascunho em 409. Recarregar o conflito incorpora mudanças externas nos campos não editados e exige novo clique em Salvar.
- Audiências usam `public`, `friends`, `close_friends` e `private`. O backend decide acesso efetivo e restringe perfil/lista/versão/histórico. A interface não interpreta `is_public` como permissão.
- Favorito de catálogo, destaque pessoal da lista e salvamento privado de texto têm controles separados. Pastas organizam somente listas favoritadas.

## Integração pendente

O código web está preparado para as adições descritas em [BACKEND-INTEGRATION.md](BACKEND-INTEGRATION.md). Elas não foram implementadas neste chat:

- Sem o endpoint de status, o seletor fica indisponível; os demais campos continuam editáveis, sem IDs fixos.
- Sem permissões na sessão, a moderação fica oculta e a rota é negada.
- Sem `current_review` no feed, mostramos o conteúdo já autorizado e o link para a discussão, sem contadores inventados nem consulta por item.
- Sair de uma audiência aceita depende de o perfil fornecer o ID da associação. Convites, aceite, recusa, cancelamento e remoção da própria audiência usam os endpoints existentes.
- A leitura do perfil retorna `viewer_follows=false` mesmo após um follow persistido. A regressão de navegador fica vermelha até a correção no backend; não há estado de relacionamento simulado para contornar essa resposta.

Os testes reais usam o seeder atual, que não fornece administrador. Verificação por e-mail/recuperação entregue via SMTP e cenário administrativo positivo continuam dependentes das fixtures e do ambiente do backend.

## Validação local — 13/11/2026

- `npm run lint`: aprovado.
- `npm run typecheck`: aprovado.
- `npm test`: 30 testes aprovados.
- Build de produção executado pelo Playwright: aprovado.
- `npm run test:e2e`: 12 cenários aprovados e uma falha de contrato, `viewer_follows=false` após follow persistido. A suíte retorna saída 1 e o CI Web permanece bloqueado até o backend corrigir esse contrato.
- Capturas reais em desktop e celular foram revisadas; a responsividade foi exercitada em 320, 390, 768 e 1440 px. Não houve alteração em código PHP, aplicação de migrations no banco utilizado ou publicação do produto.

## Produção

Execute `npm ci` e `npm run build`; o resultado fica em `dist`. Configure fallback de rotas para `index.html`. Quando a origem for compartilhada, encaminhe `/api` e `/sanctum` para o Laravel antes do fallback. O proxy do Vite existe apenas em desenvolvimento.

Publicação, aplicação de migrations no banco utilizado e decisões de provider/e-mail são operações separadas. Vídeos, importações administrativas, posts independentes, recomendações algorítmicas, mensagens privadas e tempo real não fazem parte desta versão.
