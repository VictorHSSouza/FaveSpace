# Contratos necessários para concluir a integração web

Requisitos para implementação no chat/branch de backend. A reescrita web não modifica PHP, migrations ou fixtures. Atualizar o OpenAPI e adicionar testes de autorização e privacidade junto de cada contrato.

## Status e sessão

1. Status integrado pelo contrato `GET /api/v1/anime/lists/statuses`: resposta `{ "data": [{ "id": 1, "status": "Watching" }] }`, sem paginação, ordenada por ID. Os IDs vêm dos registros reais; ID 1 é ilustrativo. A leitura exige conta ativa e `anime.view`. O frontend usa os IDs retornados, inclusive para reconhecer Completed, e mantém os demais campos disponíveis se a coleção estiver vazia. A implementação foi conferida no checkout local do backend; precisa acompanhar a integração dessa branch para estar disponível no CI e em outros ambientes.
2. `GET /api/v1/user`: adicionar `permissions: string[]` com permissões efetivas, inclusive as herdadas das roles. O guard administrativo exige `users.manage`; o backend continua autorizando cada ação.

## Feed

Adicionar `user.avatar: string | null` e `current_review: object | null`, mantendo os campos legados. O objeto usa os mesmos nomes da leitura de review:

```text
id, kind, review, visibility, review_publication_id,
version_number, is_current, created_at,
comments_count, likes_count, shares_count,
viewer_liked, viewer_shared, viewer_favorited, favorite_id,
can_share
```

`kind` é `franchise` no feed atual. `current_review` deve ser `null` quando não houver versão atual acessível, sem fallback para uma antiga. `can_share` considera também perfil, lista, bloqueios e moderação. Contadores e estados são calculados em lote; não adicionar consultas por item. Os campos externos `favorites_count`/`viewer_favorited` continuam representando favorito da **lista**, enquanto os internos representam estado da **review**.

O frontend usa o contrato legado sem buscas adicionais por review enquanto essa adição não estiver disponível. No detalhe de review, é útil fornecer também `can_share`, mantendo a autorização final no endpoint da ação.

## Saída individual de amigos próximos

Adicionar `viewer_close_friend_membership_id: number | null` à leitura de perfil quando o visitante fizer parte da audiência do autor. Expor somente o identificador da associação do próprio visitante, incluindo no cartão básico necessário para permitir a saída; não expor outros membros. A interface usa o DELETE existente `/close-friends/{membership}`. A flag `viewer_is_close_friend` sozinha não fornece o ID necessário.

## Fixtures e validação

### Regressão encontrada em execução real

Após `POST /users/{owner}/follow` retornar 200, `GET /profile/{owner}` retorna `followers_count=1` e `viewer_follows=false`. Reproduzido em duas contas do seeder isolado; o feed confirma que o follow foi persistido. Isso impede apresentar o botão de deixar de seguir de forma coerente. Revisar os aliases das relações de usuários em `withAudienceState`, incluindo `viewer_follows` e `follows_viewer`, e testar as duas direções via HTTP. O teste `contrato do perfil confirma o follow gravado` mantém essa falha visível no CI até a correção. O frontend não altera PHP nem fabrica o estado retornado.

O setup web passou a reutilizar `FrontendIntegrationSeeder`, em SQLite descartável de nome `favespace_integration_browser_<porta-web>.sqlite`, no diretório ignorado `apps/web/.local`. Não depende mais da fixture `tests/Fixtures/browser.php`, ausente neste checkout.

Ampliar o contrato de fixtures ou disponibilizar seeder dedicado documentado para conta administrativa, usuário não verificado, suspenso, cinco audiências e perfis públicos/privados, histórico restrito, temporadas e conteúdo com spoiler. Retornar IDs estruturados; manter as proteções contra execução em banco real. Credenciais e chave dos testes não devem ser usadas na aplicação.

A suíte web atual exercita cookies/CSRF reais, sessão, catálogo, PATCH/versionamento, conflito entre duas abas, revogação de leitura por audiência privada, solicitações de follow e inclusão direta em amigos próximos, moderação negativa, temas e responsividade. Administração positiva, entrega de e-mails e a matriz completa com fixtures expandidas permanecem critérios de integração pendentes; não são declarados como aprovados por testes simulados.

## Contratos de privacidade incorporados — 16/11/2026

O frontend acompanha o OpenAPI atualizado: perfil public/private, conteúdo com followers, follow público imediato ou solicitação privada (200/202), coleções recebidas/enviadas, aceite/recusa, cancelamento, remoção de seguidores e amigos próximos incluídos diretamente entre seguidores efetivos. Os endpoints de convites aposentados com 410 foram removidos da aplicação.

Alterações de privacidade usam exclusivamente PUT /profile/me com confirmação dos efeitos. A API converte audiências e aceita pedidos ao abrir o perfil; o frontend limpa o cache afetado e não replica essa conversão. Os editores revalidam o perfil antes de escrever sem descartar rascunhos. Notificações follow_requested/follow_accepted têm destinos próprios.

As portas de teste podem ser escolhidas por WEB_TEST_PORT/WEB_TEST_API_PORT. Cada porta web recebe um SQLite descartável próprio, validado antes de migrate:fresh; a suíte não reutiliza servidores existentes.

A regressão de viewer_follows foi reproduzida novamente por HTTP em 16/11/2026, após incorporar o novo backend: o follow é gravado e followers_count vale 1, mas viewer_follows continua false. Os novos fluxos de solicitações e privacidade passam; o teste de contrato permanece reprovando até a correção no backend.

O banco de preview e os bancos de teste ficam em apps/web/.local. O Playwright limpa somente test-results/browser. Isso corrige a queda de 16/11/2026 causada pela exclusão automática do antigo SQLite de preview em test-results; a recuperação usou a última fixture disponível, sem alterar o banco da aplicação.

## Busca e filtros de Minha lista

`GET /api/v1/anime/lists` aceita somente `page` no contrato e no controlador atuais. Por isso, busca e filtro de status do frontend atuam explicitamente nos itens da página atual, sem enviar parâmetros que a API ignoraria nem carregar toda a coleção.

Para oferecer busca em toda a lista, o backend precisará filtrar por título original/inglês e status antes de paginar, retornando os metadados do resultado filtrado. Deve contemplar listas sem status e documentar os parâmetros no OpenAPI. A integração web poderá então usar esses parâmetros nas funções de API e nas chaves das consultas. Isso permanece separado desta entrega de frontend.
