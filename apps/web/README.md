# FaveSpace Web

Frontend em Vue 3 e TypeScript, com home pessoal em `/inicio`, feed social em `/atividades` e biblioteca com modos compacto, diário e avaliações. Usa Vite, Vue Router, TanStack Query, Axios, Tailwind e Lucide. Conteúdo e imagens vêm da API; não há catálogo, login ou contadores simulados na aplicação.

## Desenvolvimento

Requer Node 24 e npm. Em `apps/web`:

```sh
npm ci
npm run dev
```

O Vite usa a porta 3000 e encaminha `/api` e `/sanctum` para `http://127.0.0.1:8000`. Inicie a API separadamente conforme sua documentação. `VITE_DEV_API_TARGET` muda o destino do proxy; `VITE_API_ORIGIN`, vazio por padrão, permite uma origem de API explícita. As variáveis `VITE_` são públicas. Não inclua segredos.

Site e API usam Sanctum stateful com cookies e CSRF. Use sempre o mesmo hostname no navegador: cookies de `localhost` e `127.0.0.1` são diferentes. Em acesso entre subdomínios, configure CORS com credenciais, domínios stateful e domínio/segurança dos cookies no backend.

### Iniciar o preview local já preparado

Na pasta `apps/web`, execute **somente**:

```sh
npm run dev:preview
```

Esse comando inicia a API na **8079** e o site em **http://localhost:3000**, com a chave, os cookies/CSRF e o SQLite dedicado do preview. Mantenha o terminal aberto; `Ctrl+C` encerra ambos. Não execute `artisan serve` ou `npm run dev` em paralelo para esse preview. Se as portas estiverem ocupadas, o comando avisa e não encerra processos de outros projetos.

O navegador mostra requisições para `localhost:3000/api/...` e `localhost:3000/sanctum/...`: o Vite as encaminha internamente à API na 8079. Isso mantém os cookies na mesma origem. A porta 8000 não é usada por este comando.

O banco `.local/favespace_integration_preview.sqlite` precisa existir; o comando nunca aplica migrations, importa dados ou recria o arquivo. O checkout da API pode ser configurado em `.local/preview.json` (arquivo local ignorado pelo Git):

```json
{ "apiDirectory": "caminho/absoluto/para/apps/api", "provider": "anilist" }
```

Sem esse arquivo, usa `../api`. Neste ambiente, a configuração local aponta para o checkout do chat de backend e mantém o catálogo AniList já importado. A chave fixa de fixture e esse banco são exclusivos de preview local; não usar para publicação.

Para iniciar apenas o frontend com `npm run dev`, configure `VITE_DEV_API_TARGET=http://127.0.0.1:8079` em `.env.local` e inicie a API com o ambiente correto. `dev:preview` configura os dois processos automaticamente, sem depender de variáveis de outro terminal.

## Verificação

```sh
npm run format:check
npm run lint
npm run typecheck
npm test
npm run build
```

Os testes verificam HTTP/CSRF, sessão e redirecionamento, PATCH parcial, concorrência de versões, audiências por tipo de perfil, solicitações de follow, amigos próximos diretos, notificações encerradas e preservação de rascunhos. A home usa totais globais e favoritos reais; alternar o modo da biblioteca preserva os resultados e filtros. O protótipo e seus testes foram substituídos.

Para testar com navegador, instale as dependências PHP travadas em `apps/api` e execute em `apps/web`:

```sh
npx playwright install chromium
npm run test:e2e
```

O Playwright compila a aplicação e inicia o preview do build na porta **3079** e Laravel na **8079**, sem reutilizar servidores existentes ou depender de HMR. As variáveis opcionais `WEB_TEST_PORT` e `WEB_TEST_API_PORT` selecionam portas livres; o banco descartável é separado por porta web para preservar previews existentes. O ambiente não precisa copiar `.env` nem gerar chave da aplicação: usa chave exclusiva de teste, provider `jikan` e e-mail em memória.

Antes de cada teste, o setup valida o caminho absoluto e recria **somente** `apps/web/.local/favespace_integration_browser_<porta-web>.sqlite`. Ele chama o seeder existente `FrontendIntegrationSeeder` em `APP_ENV=testing`; o servidor usa `APP_ENV=local` para exercitar CSRF real. Não utilize esse arquivo como banco de desenvolvimento. Nenhuma migration é aplicada ao banco da aplicação.

`PLAYWRIGHT_CHROMIUM_EXECUTABLE_PATH` permite um Chromium já instalado. Relatórios, traces e capturas ficam nos diretórios ignorados `playwright-report` e `test-results`. A suíte usa um worker, pois recria o mesmo banco isolado entre cenários. O CI Web executa lint, tipos, testes, build e Playwright; o workflow da API permanece independente.

## Arquitetura e comportamento

As responsabilidades, convenções e exemplos de componentes estão em [ARCHITECTURE.md](ARCHITECTURE.md).

- `src/features`: páginas, contratos e funções de API por área. `queries.ts` reúne consultas e chaves; composables `use*.ts` coordenam formulários e operações. Páginas não acessam transporte HTTP ou definem consultas TanStack diretamente; o lint verifica essa separação.
- `src/lib`: transporte HTTP, cache, aparência, formatação, mensagens e execução de ações com cooldown de 429. `invalidateAfter` centraliza os grupos de consultas afetados por cada operação.
- `src/components/ui` e `src/layouts`: controles, campos com erros associados, botões/links, abas, diálogo, estados e estrutura responsiva. O seletor de audiência fica em perfis por depender das regras de privacidade. Rotas carregam páginas sob demanda; alterações apenas na query preservam o foco do controle.
- O botão ao lado da marca recolhe o menu desktop para uma faixa de ícones e libera espaço para o conteúdo. Links mantêm nomes acessíveis, dicas e ações de conta; a escolha permanece ao navegar, sem persistência no navegador. Até 760 px, a faixa compacta é automática; até 490 px, permanece a navegação inferior. O favicon SVG usa o monograma `f.` verde, sem dependência de fontes.
- `src/styles/app.css`: entrada do Tailwind e cores semânticas ligadas aos temas. `tokens.css` define os temas; `controls.css` e `components.css` concentram os padrões reutilizáveis. Estilos de componentes e de `main.css` usam a camada `components`, permitindo que utilitários das telas prevaleçam. Minha lista usa tabela semântica em colunas largas e lista com Grid nas estreitas, alternadas por consultas de contêiner. Ambas compartilham dados, apresentação dos campos, paginação e editor; somente a apresentação visível participa da navegação por teclado. O clique na linha da tabela é um atalho para o link real da obra, preservando edição e review.
- Minha lista segue as colunas da referência: posição, capa, obra, status, nota, tier e ações. Progresso e quantidade de episódios ficam junto aos metadados da obra. No celular, status e nota permanecem visíveis. A coluna Tier mostra indisponibilidade: a API atual não fornece essa classificação e ela não é calculada a partir da nota.
- Minha lista envia busca, status e ordenação à API antes da paginação. A busca literal considera os títulos das franquias e temporadas, ignora maiúsculas e aplica debounce de 350 ms com cancelamento. `q`, `status_id`, `sort` e `order` ficam na URL; alterar um deles retorna à primeira página e preserva os demais parâmetros. Limpar filtros mantém a ordenação. As opções vêm de `/anime/lists/filters`, com IDs reais de status e opção Sem status. É possível ordenar por título original, status, nota, adição e atualização em ambos os sentidos; o padrão é atualização mais recente. A ordem, os totais e os valores sem nota são tratados pelo backend, sem reordenar ou filtrar a página no navegador. Respostas `429` suspendem novas buscas durante o `Retry-After`.
- O cache remoto não é persistido. Logout e expiração cancelam requisições e apagam cache e sessão; mudanças de relacionamento resetam dados sociais. Aparência é a única preferência persistida no navegador.
- Texto é renderizado por interpolação Vue; não usamos `v-html`. URLs de imagens aceitam HTTP/HTTPS e têm fallback.
- O catálogo conserva busca/tipo/página na URL e usa debounce de 350 ms com cancelamento. O feed pagina manualmente, deduplica IDs de lista e revalida ao retornar à página.
- O editor cria pelo POST e atualiza pelo PATCH da lista/temporada. Envia somente campos alterados, inclui `expected_review_id` quando envia texto e preserva rascunho em 409. Recarregar o conflito incorpora mudanças externas nos campos não editados e exige novo clique em Salvar.
- Perfis usam somente `public` e `private`. Conteúdo usa `public`, `followers`, `friends`, `close_friends` e `private`; o seletor considera a privacidade atual do proprietário. Antes de salvar, o editor revalida o perfil e preserva o rascunho se uma audiência se tornar incompatível. O backend decide o acesso efetivo.
- Alterar a privacidade exige confirmação: tornar privado mantém seguidores e converte Público para Seguidores; tornar público aceita pedidos pendentes e converte Seguidores para Público, incluindo versões e históricos. A conversão é feita pela API.
- Perfis privados recebem solicitações. Configurações permite aceitar, recusar e cancelar pedidos. Amigos próximos são seguidores incluídos diretamente, sem convite ou notificação. Remover um seguidor também remove sua associação de amigos próximos.
- Tema verde, catálogo com cartões horizontais, biblioteca em linhas e detalhes com capa maior. O feed mantém pessoas e reviews em primeiro plano; apenas dados e imagens da API são apresentados.
- Favorito de catálogo, destaque pessoal da lista e salvamento privado de texto têm controles separados. Pastas organizam somente listas favoritadas.

## Integração pendente

O código web está preparado para as adições descritas em [BACKEND-INTEGRATION.md](BACKEND-INTEGRATION.md). Elas não foram implementadas neste chat:

- O seletor consome `GET /api/v1/anime/lists/statuses`, usando os IDs reais. O endpoint está implementado no checkout local do backend e precisa estar presente na versão da API executada. Falha ou coleção vazia mantém os demais campos editáveis.
- Sem permissões na sessão, a moderação fica oculta e a rota é negada.
- Sem `current_review` no feed, mostramos o conteúdo já autorizado e o link para a discussão, sem contadores inventados nem consulta por item.
- Sair individualmente de amigos próximos depende de o perfil fornecer o ID da associação. A gestão da própria audiência usa inclusão direta e remoção; os endpoints legados de convites (410) não são chamados.
- A leitura do perfil retorna `viewer_follows=false` mesmo após um follow persistido. A regressão de navegador fica vermelha até a correção no backend; não há estado de relacionamento simulado para contornar essa resposta.

Os testes reais usam o seeder atual, que não fornece administrador. Verificação por e-mail/recuperação entregue via SMTP e cenário administrativo positivo continuam dependentes das fixtures e do ambiente do backend.

## Validação local — 16/11/2026

- Lint, TypeScript, build de produção e `git diff --check`: aprovados.
- `npm test`: 35 testes unitários aprovados.
- Playwright: 16 cenários aprovados e uma falha de contrato, `viewer_follows=false` após follow persistido. A suíte retorna saída 1; o CI Web continua bloqueado por essa regressão do backend.
- A integração real cobre cinco audiências, solicitações/decisões/cancelamento, inclusão direta em amigos próximos, remoção de seguidores com perda de acesso, conversões public/private e rascunho preservado após alteração em outra sessão.
- A edição de nota em franquia Completed envia somente score e mantém protegida a versão atual. A preparação desse cenário usa o ID retornado pelo seeder descartável; o seletor foi posteriormente alinhado ao endpoint `/api/v1/anime/lists/statuses`.
- Páginas revisadas em 320, 390, 768 e 1440 px, com nota visível no celular e foco restaurado ao fechar o editor pelo teclado. Capturas em temas claro e escuro usam somente conteúdo da API de teste, incluindo imagens ausentes.
- Execução local nas portas isoladas 3089/8089, com `favespace_integration_browser_3089.sqlite`. O banco da aplicação não foi alterado. O preview antigo compartilhava a pasta de resultados e caiu; a causa e a correção estão descritas abaixo. Não houve alteração em PHP ou publicação do produto.

## Validação da organização — 17/11/2026

- Lint, TypeScript, build de produção e 48 testes unitários aprovados. A base anterior tinha 40 testes unitários aprovados.
- Suíte completa após a migração: 20 cenários de navegador aprovados e a mesma falha de contrato `viewer_follows=false` já presente na base (18 aprovados e essa falha). O teste permanece ativo; a execução completa retorna saída 1 e não deve ser apresentada como totalmente aprovada.
- Verificação final dos controles: três cenários aprovados, cobrindo erros 422 associados aos campos sem perder o formulário, abas por teclado preservando foco/URL/tema e aparelho com toque com fonte mínima de 16 px nos campos e alvos de botão de pelo menos 44 px.
- Minha lista conserva tabela/Grid, edição e review independentes, nova aba, seleção de texto e foco após redimensionar. Capturas em temas claro/escuro e larguras entre 320 px e desktop foram revisadas.
- Testes realizados em 3089/8089 com SQLite descartável. Preview em localhost:3000 e proxy da API conferidos; dados de desenvolvimento não foram recriados. A alteração local do usuário para 1440 px permanece fora dos commits.
- Nenhuma mudança em endpoints públicos, PHP, migrations, fixtures ou dependências. A organização e os padrões de manutenção estão em [ARCHITECTURE.md](ARCHITECTURE.md). As pendências de integração do backend permanecem documentadas.

## Validação da ordenação — 17/11/2026

- Lint, tipos, build de produção e 54 testes unitários aprovados.
- Seis cenários de navegador pertinentes aprovados: busca/status/ordenação em 320 e 1440 px, navegação e ações da tabela/lista, apresentação responsiva e PATCH parcial de Completed. API real e SQLite descartável em 3099/8099.
- Preview com os três animes reais conferido por título crescente/decrescente e maior nota; a ordem visual acompanha a API, sem escrita nas listas. Sem rolagem horizontal em 320 px. As edições locais de largura e da seta da linha foram preservadas fora do commit.
- A suíte completa de navegador não foi reexecutada nesta entrega; a regressão de `viewer_follows` e as demais pendências do backend continuam documentadas.

## Isolamento de execução e resultados

O Playwright limpa sua pasta de saída ao iniciar. A saída agora é `test-results/browser`; bancos SQLite e caches de execução ficam em `.local`, fora dessa pasta e ignorados pelo Git e pelo watcher do Vite. O setup só recria o arquivo de teste correspondente à porta web, nunca o banco do preview.

Em 16/11/2026, o preview antigo apontava para um SQLite em `test-results`, que foi removido pela limpeza automática da suíte. A API continuou ativa, mas sessão e CSRF passaram a retornar 500. O preview foi restabelecido com uma cópia da última base de teste disponível em `.local/favespace_integration_preview.sqlite`, separada dos testes; o estado anterior do arquivo removido não foi recuperado. O banco da aplicação não foi modificado.

## Produção

Para a VM de homologação com Docker Engine e Compose, consulte [DEPLOYMENT.md](DEPLOYMENT.md). A configuração em `compose.yaml` inicia somente o frontend, na porta local 8080, e documenta o contrato HTTP da API, o túnel SSH e os comandos de atualização. O backend e o banco precisam de uma entrega própria.

Execute `npm ci` e `npm run build`; o resultado fica em `dist`. Configure fallback de rotas para `index.html`. Quando a origem for compartilhada, encaminhe `/api` e `/sanctum` para o Laravel antes do fallback. O proxy do Vite existe apenas em desenvolvimento.

Publicação, aplicação de migrations no banco utilizado e decisões de provider/e-mail são operações separadas. Vídeos, importações administrativas, posts independentes, recomendações algorítmicas, mensagens privadas e tempo real não fazem parte desta versão.

## Refatoração visual — 29/11/2026

O layout segue os HTMLs fornecidos, com verde, sistema tipográfico do navegador, lateral desktop recolhível e gaveta abaixo de 1024 px. A coluna de apoio e a tabela antiga foram removidas. Somente tema, lateral recolhida e modo da biblioteca são persistidos; dados privados continuam em memória.

Tailwind e plugin Vite estão alinhados em `^4.3.5`. Prettier ordena classes com o plugin oficial. Vitest foi atualizado para 5.1.2, compatível com Node 24 e Vite 7, removendo os alertas críticos da antiga cadeia de testes; não foi aplicado `npm audit fix --force`.

```sh
npm run format
npm run test:container
```

O teste de container exige Docker Linux ativo. Compila uma imagem, inicia Nginx sem privilégios em porta local dinâmica, verifica saúde, rotas da SPA, cache de assets e separação de `/api` e `/sanctum`, e remove somente os recursos temporários criados pelo próprio teste. Não conecta nem publica na VM. O CI web executa o mesmo comando.

Ver responsabilidades e padrões em [ARCHITECTURE.md](ARCHITECTURE.md). Os contratos futuros de tiers e personagens estão em [BACKEND-INTEGRATION.md](BACKEND-INTEGRATION.md).

Validação desta entrega:

- Formatação, lint, TypeScript, build e 65 testes unitários aprovados.
- Playwright com API real em SQLite descartável, portas 3099/8099: 27 cenários aprovados; um reprovado por `viewer_follows=false` após follow persistido. O teste de contrato permanece ativo e a suíte retorna saída 1.
- Revisão com Cowboy Bebop, Fullmetal Alchemist: Brotherhood e Samurai Champloo do preview existente: oito telas em 320, 390, 768, 1024 e 1440 px, sem rolagem horizontal ou erros de JavaScript. Temas claro/escuro, três modos e capas indisponíveis revisados; dados de desenvolvimento preservados.
- Build Linux e smoke test de Nginx aprovados em Docker local, com limpeza dos recursos temporários. O teste verifica o proxy com upstream indisponível; não representa publicação nem aceite do backend na VM.
- `npm audit --omit=dev`: nenhum alerta nas dependências de produção. Restam alertas moderados na cadeia de desenvolvimento; esta entrega não atualiza todas as ferramentas para novas versões principais.

A matriz de fixtures administrativas positivas e entrega de e-mail continua pendente no backend. O PR permanece como rascunho enquanto a regressão do contrato estiver aberta.

## Conteúdo e movimentos do HTML — 30/11/2026

A home mantém os blocos Animes favoritos, Personagens favoritos e citações, além de “O que seus amigos estão assistindo?”. Personagens favoritos representam a biblioteca pessoal. Os movimentos incluem transição da lateral, capa inclinada com hover, zoom/overlays de capas por mouse e teclado e realce dos cartões. Os três modos da biblioteca têm composições distintas, com rodapé no diário e tier nas avaliações.

Rotas adicionadas: `/personagens`, `/personagens?aba=biblioteca`, `/personagens/{id}` e `/tierlist?categoria=franchise|anime|character`. Os recursos do PR #12 usam a API real, incluindo review/histórico de personagem, cinco audiências, tiers configuráveis, escolha automática/manual, conflitos e PNG. A exportação percorre todas as páginas; não exporta somente o filtro/página visível da biblioteca.

Citações por personagem estão integradas. **A citação aleatória da home ainda depende do endpoint global do backend.** O bloco informa indisponibilidade; não contém texto fixo nem seleção simulada. Imagens de personagens também dependem do enriquecimento do recurso da API. Ver o contrato solicitado em [BACKEND-INTEGRATION.md](BACKEND-INTEGRATION.md).

O banco utilizado pelo ambiente precisa ter as migrations do PR #12. Esta entrega não aplica migrations no banco da aplicação nem publica na VM.

Validação da integração de 30/11: formatação, lint, tipos, build e 73 testes unitários aprovados. Playwright completo: **30 aprovados e uma falha conhecida de `viewer_follows` no backend**; a suíte permanece com saída 1. Os oito cenários direcionados de personagens/tiers, apresentação e navegação também passaram após corrigir o payload de criação. O teste de overlays por mouse/teclado e movimento reduzido passou. O build Linux e o smoke test do Nginx foram aprovados. Não houve mudança no banco da aplicação ou nos HTMLs de referência.
