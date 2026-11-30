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

## Busca, filtros e ordenação de Minha lista — 17/11/2026

O frontend consome `GET /api/v1/anime/lists` com `page`, `q`, `status_id`, `sort` e `order`. O backend aplica busca e filtros antes de paginar e retorna os totais filtrados. A busca é literal, sem normalização de acentos ou reordenação de palavras, e inclui títulos de temporadas; a interface preserva todos os resultados retornados mesmo quando o título da franquia não contém o termo.

`GET /api/v1/anime/lists/filters` fornece os status reais e os campos ordenáveis. O seletor apresenta somente os campos reconhecidos anunciados pela API: `title`, `status`, `score`, `created_at` e `updated_at`, com `asc`/`desc`. O padrão é `updated_at desc`. A opção de título informa que a API usa o título original; a exibição continua preferindo inglês. Status segue os nomes da API. Nota usa o valor efetivo manual ou calculado; valores nulos ficam ao final nos dois sentidos. Desempate e ordenação são exclusivos do backend.

Busca, status e ordenação compõem a chave de cache e a URL. Alterações cancelam a consulta substituída e retornam à primeira página; limpar busca/status preserva a ordenação e outros parâmetros. `429` respeita `Retry-After` mesmo se o usuário mudar a seleção durante a espera. Os erros `422` de busca e status são associados aos campos. O editor mantém `/anime/lists/statuses` e o PATCH transacional existentes.

## Home, modelos de apresentação e integrações futuras — 29/11/2026

A home usa `GET /anime/lists?sort=score&order=desc` para o total global e a maior nota pessoal; valores nulos ficam ao final conforme contrato existente. Outra consulta com `score_min=10&score_max=10` fornece a quantidade global de notas 10. `GET /me/favorites/catalog` fornece total e primeiras capas acessíveis. Não há contadores fictícios nem consulta adicional por item.

Os tipos incorporam campos existentes de datas, anos, episódios, estúdios, gêneros e notas de catálogo. Coleções com resumo de franquia limitado a identidade, título e imagem omitem os demais metadados. Para enriquecer biblioteca/favoritos, adicionar resumos de ano, episódios, estúdio e gêneros em lote no recurso da coleção. Incluir `title_english` nos destinos dos favoritos permite manter a mesma preferência de título da biblioteca. Não ampliar o frontend com N+1.

### Tier manual opcional

Proposta para o chat de backend: campo `tier` anulável na entrada da franquia e temporada, independente de `score` e `score_manual`. Definir e documentar o conjunto permitido (proposta inicial S/A/B/C/D/E/F), retorno nas leituras e escrita no PATCH transacional existente. Omitir preserva; `null` limpa. Mudanças de tier não criam versão de review sem alteração de texto. Manter audiências, conflito de review quando aplicável e validação 422.

Visualização/exportação de TierList será uma entrega própria após o contrato existir. Não há seletor, classificação automática pela nota ou exportação simulada na interface atual.

### Personagens e favoritos pessoais

`GET /character` já permite filtrar por franquia/anime e paginar nomes. A aba Personagens só consulta quando aberta e usa iniciais quando não houver imagem. O recurso atual não fornece imagem nem operações de favorito pessoal.

Solicitar `image: string | null`, estado `viewer_favorited` e operações autenticadas idempotentes para favoritar/remover personagem, além de coleção paginada do próprio usuário com total e destinos acessíveis. Os caminhos e schemas finais devem ser definidos no OpenAPI do backend antes da integração. O contador `favourites` do provider não representa o favorito do visitante.

A home não apresenta personagens favoritos enquanto esse contrato estiver ausente. Não copiar imagens ou dados fictícios dos HTMLs de referência para a aplicação.

### Resultado da regressão de relacionamento

Revalidado em 29/11/2026 contra o backend deste checkout: a suíte completa teve 27 aprovações e uma falha. O cenário `contrato do perfil confirma o follow gravado` continua recebendo `followers_count=1` e `viewer_follows=false`. Solicitação/aceite/recusa/cancelamento, remoção de seguidor, amigos próximos e revogação de leitura passaram nos cenários existentes. A asserção do contrato continua ativa; o frontend não fabrica esse estado.

A suíte mantém API real e banco SQLite descartável nas portas 3099/8099. Esses resultados não cobrem a matriz administrativa positiva nem entrega SMTP, ainda dependentes das fixtures descritas acima.

## Integração do PR #12 e fidelidade ao HTML — 30/11/2026

Esta seção substitui as propostas anteriores de tiers e biblioteca de personagens: os contratos do PR #12 já estão integrados no frontend. Categorias de tiers usam IDs, nomes, faixas e revisões retornados pelo backend, incluindo modo automático/manual, PATCH transacional e ordenação interna com `expected_revision`. A biblioteca pessoal de personagens alimenta o bloco Personagens favoritos, conforme decisão do produto; não há uma marcação de favorito separada nem uso de `favourites` do provider como preferência pessoal.

As leituras e escritas de personagens, review atual, histórico, audiências, interações e notificações usam os endpoints existentes. Ao criar uma entrada com review, o backend também exige `expected_review_id: null`; o frontend o envia junto das audiências explícitas apresentadas no editor. Exclusão não promove versões antigas. O feed distingue `character_review_update` e `franchise_list_update`, inclusive ao deduplicar IDs.

### Dependência prioritária: seleção global de citações

A coleção `GET /character/{character}/quotes` já está integrada na página do personagem, com paginação, idioma e revelação explícita de spoiler. O componente não monta o texto do spoiler antes do consentimento. Não há frase de Subaru fixa na aplicação.

A home contém o bloco visual de citações ao lado dos personagens, mas a seleção aleatória global ainda não existe no OpenAPI/rotas. Solicitar no chat de backend:

```text
GET /api/v1/character-quotes/random?language=pt-BR&exclude_id={id}
{ data: null | {
  id, character_id, text, language, is_spoiler,
  character: { id, name, image? },
  work: null | { id, title, title_english? }
} }
```

Selecionar somente citações sem spoiler e personagens disponíveis ao visitante, respeitando provider, conteúdo adulto e autorização. A atribuição de obra deve vir do backend quando existente, sem inferência por nome no navegador. `data: null` significa ausência de candidato, inclusive ao excluir a citação atual. O frontend não chama essa rota proposta antes de sua implementação e confirmação; não consulta uma coleção por personagem para simular seleção global e não oferece um botão de troca que ainda não funciona.

Depois do contrato: seleção inicial em pt-BR, troca somente pelo usuário, sem polling/refetch ao focar, cancelamento de requisições, cooldown e preservação da citação atual em erro. O componente e o controlador desses estados já estão preparados e testados com fontes injetadas exclusivamente nos testes. A ligação à API e sua validação real permanecem pendentes; o estado atual informa a indisponibilidade.

### Imagens e resumos

`CharacterResource` ainda não retorna `image` nem resumo da obra. O frontend usa fallback e os dados presentes, sem retratos fixos da referência. Solicitar imagem e atribuição/resumo de obra no catálogo e nas coleções, resolvidos em lote. A coleção de favoritos de catálogo também precisa de metadados resumidos para preencher gênero/sinopse/nota nos overlays sem N+1.

### Operação e testes

As migrations do PR #12 precisam existir no banco do ambiente para os recursos funcionarem. A execução em banco da aplicação e a publicação na VM continuam sendo operações separadas. Testes web aplicam migrations apenas no SQLite descartável protegido. A fixture atual permite testar personagens e tiers, mas não oferece personagem com citações preenchidas nem conta administrativa: leitura vazia é verificada com API real e spoiler/texto seguro com testes de componente. A matriz de citações reais preenchidas depende da ampliação das fixtures pelo backend.

### Validação web desta integração

Formatação, lint, tipos, build e 73 testes unitários aprovados. A suíte completa de navegador terminou com 30 aprovações e uma falha do contrato já registrado de `viewer_follows`, mantida ativa. Os novos fluxos passaram: cadastro e edição de personagem, tier automático/manual, publicação/leitura de review, conflito preservando rascunho, configuração de escala e download PNG. Citações por personagem foram verificadas com coleção vazia real; spoiler e troca global foram verificados como comportamento de componentes/controlador, sem declarar o endpoint global disponível. O teste de hover/foco/movimento reduzido e as revisões entre 320 e desktop passaram.
