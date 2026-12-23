# FaveSpace Web

Frontend em **Vue 3 + TypeScript + Vite**, estilizado com **Tailwind CSS v4**. Foi recriado a partir do protótipo HTML (`index.html`, `lista.html`, `anime.html`), e todo o conteúdo vem da API Laravel em `apps/api`: não há dados simulados.

## Telas

| Rota                                                                                                                                               | Tela                                                                                                                                                                                                                                                                                                                                                                                   | Endpoints principais                                                                                                                                                 |
| -------------------------------------------------------------------------------------------------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- | -------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| `/entrar`                                                                                                                                          | Login, cadastro e “Esqueci minha senha” (`?modo=cadastro`, `?modo=senha`)                                                                                                                                                                                                                                                                                                              | `/sanctum/csrf-cookie`, `POST /login`, `POST /register`, `POST /password/forgot`                                                                                     |
| `/redefinir-senha`                                                                                                                                 | Nova senha pelo link do e-mail (a API gera `/reset-password?token=…&email=…`, que é um alias desta rota)                                                                                                                                                                                                                                                                               | `POST /password/reset`                                                                                                                                               |
| `/`                                                                                                                                                | Home: destaque, contadores, animes mais bem avaliados, personagens, citação                                                                                                                                                                                                                                                                                                            | `/anime/lists?sort=score`, `/me/favorites`, `/character/lists`, `/character/quotes/random`                                                                           |
| `/biblioteca`                                                                                                                                      | Minha lista com modos **compacto**, **diário** e **avaliações**, busca, filtro de status, ordenação e paginação                                                                                                                                                                                                                                                                        | `/anime/lists`, `/anime/lists/statuses`                                                                                                                              |
| `/biblioteca/:id`                                                                                                                                  | Detalhe da entrada: avaliação pessoal, abas (visão geral, personagens, resenha), favoritar, editar e remover                                                                                                                                                                                                                                                                           | `/anime/lists/{id}`, `/anime/franchises/{id}`, `/character?franchise_id=`                                                                                            |
| `/explorar`                                                                                                                                        | Busca única de animes, personagens e pessoas (abas Tudo, Animes, Personagens, Pessoas; `?q=`, `?aba=`); sem busca, mostra sugestões de quem seguir (dispensáveis)                                                                                                                                                                                                                      | `/anime/franchises`, `/character/search`, `/users/search`, `POST /anime/lists`, `/me/suggestions`                                                                    |
| `/tiers`                                                                                                                                           | Tier list de animes e de personagens (`?aba=personagens`), agrupada pelas faixas do usuário                                                                                                                                                                                                                                                                                            | `/me/tier-settings/{franchise,character}`, `/anime/lists?sort=tier`, `/character/lists?sort=tier`                                                                    |
| `/personagens`                                                                                                                                     | Meus personagens (com nota) e catálogo para descobrir, com busca e paginação                                                                                                                                                                                                                                                                                                           | `/character/lists`, `/character/search`                                                                                                                              |
| `/personagens/:id`                                                                                                                                 | Personagem: ficha, nota e resenha (modal), citações e "Sobre"                                                                                                                                                                                                                                                                                                                          | `/character/{id}`, `/character/{id}/quotes`, `POST/PATCH /character/lists`                                                                                           |
| `/feed`                                                                                                                                            | Notas e resenhas de quem você segue; curtir, comentar (com respostas e aviso de spoiler), salvar e denunciar — também nas páginas de anime e de personagem                                                                                                                                                                                                                             | `/feed`, `/reviews/{kind}/{id}/like\|favorite\|comments\|reports`, `DELETE /comments/{id}`                                                                           |
| `/perfil`, `/perfil/:id`                                                                                                                           | Perfil próprio (editar nome, usuário e bio) ou de outra pessoa (seguir); no perfil de outra pessoa, compatibilidade de gosto (% e animes em comum, com concordâncias e maior divergência)                                                                                                                                                                                              | `/profile/me`, `/profile/{id}`, `/users/{id}/follow`, `/anime/users/{id}/lists`, `/users/{id}/compatibility`                                                         |
| `/perfil/conexoes`, `/perfil/:id/conexoes`                                                                                                         | Seguidores, seguindo e (no próprio perfil) pedidos para seguir: aceitar, recusar, cancelar                                                                                                                                                                                                                                                                                             | `/users/{id}/followers`, `/users/{id}/following`, `/me/follow-requests`, `PATCH /follow-requests/{id}`                                                               |
| `/t/:token` (público, sem login) e o botão **Compartilhar** em `/tiers`                                                                            | Publica a tier list (animes ou personagens) num link com prévia para WhatsApp/X; dá para atualizar a imagem, copiar o link e desativar. Em produção, `/share` e `/api` precisam chegar à API (o Vite já repassa no dev)                                                                                                                                                                | `/me/tier-shares`, `/public/tier-shares/{token}`, `/share/tiers/{token}`                                                                                             |
| Citações (personagem, Home e Explorar)                                                                                                             | Qualquer pessoa sugere citações na página do personagem (entram na fila da moderação); curtidas nas citações; "Citações mais curtidas" no Explorar; aba Sugestões em `/admin/citacoes` para aprovar, rejeitar ou corrigir                                                                                                                                                              | `POST /character/quotes`, `/character/quotes/{id}/like`, `/character/quotes/ranking`, `/me/quote-suggestions`, `/moderation/character-quotes?status=pending`         |
| Home e Explorar (sem busca)                                                                                                                        | "Outono de 2026 entre quem você segue": animes da temporada que as pessoas que você segue veem ou terminaram, com a nota média entre elas e quem está vendo; se a temporada estiver vazia, mostra o que essas pessoas estão assistindo agora                                                                                                                                           | `/seasons/current/friends`                                                                                                                                           |
| Conquistas (perfil, `#conquistas`)                                                                                                                 | 12 selos (primeiro anime, 10/50/100 animes, resenhas, personagens, tier list completa, desafios, citação aprovada, 10 seguidores) com progresso; aviso "Conquista desbloqueada" ao navegar, com atalho para o perfil                                                                                                                                                                   | `/users/{id}/achievements`, `POST /me/achievements/check`                                                                                                            |
| `/colecoes`, `/colecoes/:id` (e o botão **Coleção** nas páginas de anime e personagem)                                                             | Coleções temáticas de animes ou personagens: criar, adicionar itens com nota, reordenar, seguir e comentar; abas Populares, De quem você segue e Minhas; vitrine no perfil                                                                                                                                                                                                             | `/collections`, `/collections/{id}/items`, `/collections/{id}/follow`, `/collections/{id}/comments`, `/users/{id}/collections`                                       |
| `/colecoes/favoritos`                                                                                                                              | Coleção automática da própria pessoa, com privacidade e compartilhar (`/perfil/:id/favoritos` para os outros): animes e personagens com coração e resenhas salvas, com "Desfazer" ao tirar                                                                                                                                                                                             | `/me/favorites`, `/me/favorites/catalog`, `/me/favorites/texts?type=review`, `/users/{id}/favorites`, `/users/{id}/favorites/catalog`, `PATCH /me/privacy`           |
| `/retrospectiva/:ano` (e o banner na Home em dezembro e janeiro)                                                                                   | Retrospectiva do ano em slides: concluídos por mês, episódios e horas, gêneros, notas mais altas, personagem do ano, resenhas, nº 1 nos desafios e comparação com quem você segue; imagem de resumo 1080×1920 para baixar ou compartilhar                                                                                                                                              | `/me/recap/{year}`                                                                                                                                                   |
| `/desafios`, `/desafios/:slug`                                                                                                                     | Desafios (melhor casal, vilão, trio…): monte um Top de até 5 (cada posição com 1, 2 ou 3 personagens), reordene, veja o ranking geral e de quem você segue depois de votar; sugira desafios; "Criar imagem" gera o Top em PNG (feed 1080×1350 ou stories 1080×1920) para baixar ou compartilhar; o perfil mostra o 1º lugar de cada desafio e o feed mostra os Tops de quem você segue | `/challenges`, `PUT`/`DELETE /challenges/{slug}/entry`, `/challenges/{slug}/ranking`, `POST /challenge-suggestions`, `/users/{id}/challenge-entries`, `/media/image` |
| `/admin/desafios` (admin)                                                                                                                          | Aprovar ou rejeitar sugestões, publicar, destacar, encerrar e apagar desafios                                                                                                                                                                                                                                                                                                          | `/moderation/challenges`                                                                                                                                             |
| `/notificacoes` (e o sininho no topo)                                                                                                              | Curtidas, comentários, pedidos para seguir (aceitar/recusar ali mesmo); contador atualizado a cada minuto                                                                                                                                                                                                                                                                              | `/notifications`, `/notifications/unread-count`, `POST /notifications/read-all`, `PATCH /notifications/{id}`                                                         |
| `/configuracoes/privacidade` (botão Privacidade no perfil)                                                                                         | Perfil público/privado, quem vê os itens novos (com opção de aplicar a tudo que já existe) e amigos próximos                                                                                                                                                                                                                                                                           | `GET`/`PATCH /me/privacy`, `/me/close-friends`, `POST /users/{id}/close-friends`, `DELETE /close-friends/{id}`                                                       |
| `/perfil/:id/biblioteca`, `/perfil/:id/biblioteca/:entrada`, `/perfil/:id/tiers`, `/perfil/:id/personagens`, `/perfil/:id/personagens/:personagem` | O que outra pessoa deixou visível, nas mesmas telas em modo leitura                                                                                                                                                                                                                                                                                                                    | `/anime/users/{id}/lists`, `/anime/lists/{id}`, `/character/users/{id}/lists`                                                                                        |
| `/admin/citacoes`                                                                                                                                  | Cadastro, edição e remoção de citações (só admin; o menu só mostra o item para quem tem permissão)                                                                                                                                                                                                                                                                                     | `/character/quotes`, `/moderation/character-quotes`                                                                                                                  |

Todas as rotas, exceto `/entrar` e `/redefinir-senha`, exigem sessão. Quando a API responde 401, o usuário volta para o login e retorna à página de origem depois de entrar. As escritas exigem e-mail verificado; sem a verificação, aparece um aviso com o botão “Reenviar e-mail”.

## Estrutura

```
src/
├── api/            # types.ts (contratos dos Resources) + index.ts (endpoints por domínio)
├── lib/            # http (fetch + Sanctum/XSRF), format, theme, storage, library
├── composables/    # useAsync/useAction, useSession, useSidebar, useToast, useLibraryRemoval
├── components/
│   ├── layout/     # AppShell, SideNav, TopBar, SiteFooter, VerifyBanner, navigation.ts
│   ├── ui/         # BaseButton, AppIcon, AppDialog, AppTabs, SegmentedControl, SearchField…
│   └── anime/      # CoverCard, CharacterCard, QuoteCard, itens da biblioteca, EntryEditor
├── pages/          # uma página por rota (lazy-loaded)
├── router/         # rotas, guard de autenticação e títulos
└── styles/app.css  # Tailwind v4 + tokens de tema + utilitários do design
```

As páginas falam com a API apenas por `src/api`. Para criar uma tela nova, adicione a rota em `router/index.ts` e, se ela entrar no menu, em `components/layout/navigation.ts`.

## Tema claro/escuro e classes

O tema usa a classe `.dark` no `<html>` (`@custom-variant dark`). O tema do sistema é seguido até o usuário clicar no botão sol/lua, e a escolha fica salva em `localStorage`. Um script no `index.html` aplica o tema antes da renderização, sem flash.

Em vez de repetir pares `dark:` em cada elemento, `app.css` define **tokens semânticos** que mudam sozinhos entre os temas:

| Classe                            | Claro / Escuro                           |
| --------------------------------- | ---------------------------------------- |
| `bg-canvas`                       | branco / preto                           |
| `text-ink`, `text-ink-strong`     | texto normal / títulos                   |
| `text-muted`                      | texto secundário                         |
| `border-line`, `divide-line`      | bordas e divisores                       |
| `bg-hover`                        | fundo de hover e campos                  |
| `text-accent`                     | lime-700 / lime-300 (contraste adequado) |
| `bg-brand`, `border-brand-strong` | lime-300 / lime-500 (botões, destaque)   |

Utilitários próprios (`@utility`) reaproveitados em todas as telas: `page-x` (padding horizontal), `card` (borda + gradiente), `surface-gradient`, `lift` (elevação no hover), `cover-grid` (grade de capas responsiva), `field` (inputs) e `focus-ring`.

## Responsividade

- **Desktop (≥ 1024px):** menu lateral fixo; o botão ☰ recolhe o menu para ícones, e o estado fica salvo.
- **Celular/tablet:** o menu vira uma gaveta com backdrop; as capas ficam em 2 colunas e os detalhes dos cards aparecem direto em telas touch, porque não existe hover.

## Desenvolvimento

Requer Node 24 e npm. Em `apps/web`:

```sh
npm install
npm run dev
```

O Vite usa a porta 3000 e encaminha `/api` e `/sanctum` para `VITE_DEV_API_TARGET` (padrão `http://127.0.0.1:8000`). Para outro destino, crie `.env.local`. Use sempre o mesmo hostname no navegador (`localhost`), porque os cookies de `localhost` e `127.0.0.1` são diferentes.

`npm run dev:preview` continua disponível: inicia a API na 8079 com o SQLite de preview em `.local/` e o site em `http://localhost:3000`. Para rodar ao lado de outro servidor, defina `WEB_PORT` e `API_PORT` (ex.: `WEB_PORT=3100 API_PORT=8180`).

### Popular o banco do preview

Os comandos abaixo usam o mesmo ambiente do `dev:preview` (o SQLite em `.local/`, nunca o `.env` da API) e buscam os dados no provider configurado em `.local/preview.json` (AniList por padrão). Não precisam do preview rodando.

```sh
# Animes pelo nome, com todos os personagens; agrupa as franquias no final
npm run preview:import -- "Frieren" "Re:Zero" "Bocchi the Rock"

# Qualquer comando artisan da API no banco do preview
npm run preview:artisan -- anime:import            # próxima página da importação em massa (ordem cronológica)
npm run preview:artisan -- character:import        # personagens do próximo anime ainda sem personagens
npm run preview:artisan -- anime:import-relations  # sequências/prequelas do próximo anime
npm run preview:artisan -- anime:rebuild-franchises
npm run preview:artisan -- db:seed --class=CharacterQuoteSeeder --force
```

## Verificação

```sh
npm run format:check
npm run lint
npm run typecheck
npm test
npm run build
npm run test:container   # exige Docker
```

## Produção

`Dockerfile`, `docker/` e `compose.yaml` não mudaram: o build gera `dist/`, servido pelo Nginx com fallback para `index.html` e proxy de `/api` e `/sanctum`. Veja [DEPLOYMENT.md](DEPLOYMENT.md).

## Avisos (toasts)

`useToast()` mostra avisos no canto da tela (`success`, `info`, `error`, com uma ação opcional). O tempo pausa enquanto o mouse ou o foco do teclado está no aviso.

Remover um anime da biblioteca não pede confirmação: a entrada some na hora e o aviso oferece **Desfazer** por 8 s. A chamada `DELETE` só é feita quando o aviso sai da tela (por tempo ou no “x”), então desfazer não perde notas nem resenhas. Se a aba for fechada ou o usuário sair da conta antes disso, a remoção é enviada na hora, com `keepalive`.

## Capas

`safeImage()` trata as capas genéricas dos provedores (o “NO IMAGE” do AniList, o ícone do MyAnimeList) como “sem capa”, e o `CoverImage` mostra as iniciais no lugar. Alguns animes têm a própria arte “NO IMAGE” cadastrada como capa no AniList; essas URLs são iguais às de capas reais e continuam aparecendo.

## Limitações conhecidas da API

- A listagem da biblioteca traz da franquia apenas título e capa. Por isso os itens mostram status e temporadas no lugar de “ano · gêneros”.
- A obra de origem do personagem (`origin_title`) é a franquia em que ele é protagonista ou, se não houver, a mais antiga. Sem nenhuma, o card mostra o nome original (kanji).
- “Baixar minha TierList” gera o PNG no navegador. Quando a CDN da capa não libera CORS, aquela capa aparece como o título do anime.
