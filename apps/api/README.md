# FaveSpace API

API Laravel para uma rede social sobre interesses pessoais, começando por animes. O catálogo é separado de listas, reviews e interações dos usuários. O provider é selecionado por configuração; há implementações AniList, Jikan e MyAnimeList.

## Ambiente e instalação

Desenvolvimento validado com PHP 8.5, Laravel 13, Sanctum 4, Spatie Permission 8 e PostgreSQL. Os testes comuns usam SQLite em memória. Composer é necessário para instalar dependências; não há nova dependência adicionada nesta implementação.

Na pasta `apps/api`:

```powershell
composer install
if (-not (Test-Path .env)) { Copy-Item .env.example .env }
php artisan key:generate
```

Configure a conexão PostgreSQL em `.env` antes dos próximos comandos. Em uma instalação existente, preserve a chave da aplicação e faça backup antes de aplicar mudanças de esquema. Os comandos de geração de chave acima são destinados à instalação inicial.

```powershell
php artisan migrate
php artisan db:seed
php artisan serve
```

Os seeders criam roles/permissões, status de listas e fontes/tipos de vídeos. Não criam um administrador com senha padrão. Atribua a role administrativa por um procedimento controlado. Esta entrega não executou migrations no schema da aplicação nem apagou os dados locais.

## Configuração principal

| Variável | Padrão/exemplo | Finalidade |
| --- | --- | --- |
| `ANIME_PROVIDER` | `anilist` no exemplo de ambiente | Provider ativo; o fallback do código permanece `jikan` |
| `ANIME_IMPORT_LIMIT` | `10` | Tamanho padrão de uma página; entre 1 e 25 |
| `FRONTEND_URL` | `http://localhost:3000` | Origem do site e destino dos links de recuperação de senha |
| `CORS_ALLOWED_ORIGINS` | `http://localhost:3000` | Lista de origens exatas separadas por vírgula; permite credenciais |
| `SANCTUM_STATEFUL_DOMAINS` | Hosts/portas do site e API | Domínios que recebem autenticação de sessão; sem protocolo |
| `SANCTUM_EXPIRATION` | `43200` | Validade máxima dos tokens Bearer, em minutos; padrão de 30 dias |
| `SESSION_DRIVER` | `database` | Sessões persistidas no banco; necessário para a revogação global de sessões implementada |
| `QUEUE_CONNECTION` | `database` | Fila para notificações; importações HTTP usam explicitamente a conexão `database` |
| `CACHE_STORE` | `database` | Cache compartilhado para limites e locks; não usar `array` entre workers reais. A homologação em Docker usa `redis` |
| `ANILIST_REQUESTS_PER_MINUTE` | `30` | Orçamento compartilhado de chamadas ao AniList; respeita também o cooldown de `Retry-After` |
| `ANIME_BULK_IMPORT_ENABLED` | `false` | Habilita os agendamentos de coleta e reinicialização de importações |
| `ANILIST_PUBLIC_USE_APPROVED` | `false` | Registro operacional de que o uso público foi esclarecido/autorizado; não concede autorização por si só |
| `MAL_CLIENT_ID` | vazio | Client ID pessoal da API oficial do MyAnimeList (`ANIME_PROVIDER=mal`); nunca versionar |
| `VAPID_PUBLIC_KEY` e `VAPID_PRIVATE_KEY` | vazio | Chaves das notificações no aparelho, criadas por `php artisan push:keys`; nunca versionar a privada. Vazias, a função fica desligada. Trocá-las obriga todos a ativar de novo |
| `TMDB_TOKEN` | vazio | Token de leitura do TMDB (`ANIME_PROVIDER=tmdb`); nunca versionar. Os termos limitam o cache a 6 meses: `catalog:refresh` renova os dados |

Para produção, configure `APP_ENV=production`, `APP_DEBUG=false`, HTTPS, `SESSION_SECURE_COOKIE=true`, origens permitidas e `SESSION_DOMAIN` conforme o domínio real. Use SMTP/provedor de e-mail próprio; o desenvolvimento local usa o SMTP do Mailpit, conforme a seção de preparação do backend. O frontend deve existir em `FRONTEND_URL/reset-password` para receber o link de recuperação.

## Autenticação do site e dos futuros clientes

Para a SPA própria, mantenha site e API sob domínios compatíveis com a autenticação stateful do Sanctum:

1. Faça `GET /sanctum/csrf-cookie` com credenciais habilitadas no cliente HTTP.
2. Faça `POST /api/v1/login` ou `/register`, enviando o cookie e o valor de `XSRF-TOKEN`, decodificado, no header `X-XSRF-TOKEN`.
3. Continue enviando cookies e CSRF nas operações de escrita. O login de uma requisição stateful cria/regenera a sessão e não devolve um Bearer token. Com `remember: true`, um cookie mantém aquele aparelho conectado por 60 dias depois que a sessão vence; `POST /logout` apaga só o cookie do aparelho atual.

Clientes móveis ou externos usam os mesmos endpoints sem uma origem stateful e recebem `token` e `expires_at`. Envie `Authorization: Bearer <token>` nas chamadas seguintes. `device_name` identifica o token, e múltiplos dispositivos são permitidos.

A expiração global também limita tokens antigos pela data de criação. `POST /logout` encerra o acesso atual; `POST /logout-all` revoga tokens e sessões de banco, inclusive o acesso atual. Troca e recuperação de senha revogam todos os acessos e exigem novo login. A revogação global não foi projetada para outros armazenamentos de sessão.

Recuperação e verificação:

- `POST /password/forgot`: resposta genérica tanto para conta existente quanto inexistente.
- `POST /password/reset`: e-mail, token, senha e confirmação; token temporário e de uso único.
- `PUT /password`: senha atual, nova senha e confirmação, com autenticação.
- `POST /email/verification-notification`: reenvio autenticado e limitado.
- `GET /email/verify/{id}/{hash}`: link temporário assinado; a assinatura comprova acesso ao link, sem exigir login.

Cadastro envia verificação por notificação em fila. As escritas de produto exigem e-mail verificado e conta ativa, incluindo perfil, follows, listas, vídeos, favoritos, bloqueios e importações. Fluxos de autenticação, senha, verificação e logout conservam seus requisitos próprios.

## Catálogo, listas e privacidade

A API usa `/api/v1`. Somente autenticação/recuperação e o link assinado de verificação dispensam login. Permissões de visualização/importação continuam distintas.

Uma `FranchiseList` pertence a um usuário e agrupa entradas `AnimeList` por anime/temporada. Reviews e histórico de notas existem nos dois níveis. Somente o proprietário autorizado recebe reviews privadas. Conteúdo ocultado pela moderação não aparece nas consultas normais.

Antes de montar o formulário da lista, consulte `GET /api/v1/anime/lists/statuses`. A resposta contém `data: [{ "id": 1, "status": "Watching" }, ...]`, ordenada por ID e sem paginação. Os IDs são os registros reais do banco: use o ID escolhido em `status_id` no cadastro/edição da lista ou da temporada, sem fixar números no frontend. A consulta exige autenticação, conta ativa e `anime.view`, mas não exige e-mail verificado. Os status padrão são Watching, Completed, Plan to Watch, Dropped e On Hold. Se a coleção vier vazia em uma instalação nova, execute `php artisan db:seed --class=AnimeListStatusSeeder`; migrations não populam essa tabela. O status Completed em uma lista de franquia continua exigindo review.

Conteúdo adulto identificado pelo catálogo é restringido por flag e gênero: listagens, busca, acesso direto, relações, listas, vídeos e interações não devem contornar a regra. Franquias com membros adultos são ocultadas como um todo. Personagens vinculados exclusivamente a animes restritos também são ocultados. Isso não substitui denúncia e moderação de conteúdo criado por usuários.

Coleções usam páginas de 25 itens, com `?page=2`. As leituras de listas retornam somente a versão atual acessível da review e até 10 notas recentes por relação. Para consultar o histórico completo, use:

- `GET /anime/lists/{franchiseList}/history/reviews` ou `/history/scores`.
- `GET /anime/lists/{franchiseList}/seasons/{animeList}/history/reviews` ou `/history/scores`.

As mesmas regras de proprietário, visibilidade e vínculo entre lista e temporada são aplicadas nesses endpoints. Atualizar uma temporada atualiza a data da lista para o feed. O feed representa o estado recente das listas seguidas acessíveis ao visitante; não é um histórico imutável de eventos.

## Pesquisa e filtros para o frontend

Use os próprios endpoints de coleção com query strings. As rotas `/search` continuam disponíveis e executam os mesmos filtros:

| Coleção | Exemplos de filtros |
| --- | --- |
| `/anime` e `/anime/all` | `q`, `title`, `type`, `status`, `season`, `year`, `season_year`, `year_from/to`, `score_min/max`, `episodes_min/max` |
| `/anime/franchises` | Os anteriores, além de `seasons_min/max`; nota média, episódios totais e ano inicial usam o resumo de todas as temporadas |
| `/character` | `q`, `name`, `gender`, `age`, `blood_type`, `favourites_min/max`, `anime_id`, `franchise_id`, `role` |
| `/anime/lists` e `/anime/users/{user}/lists` | `q`, `status_id`, `visibility`, `favorite`, `score_min/max`, `franchise_id` |
| `/anime/lists/seasons` e `/anime/users/{user}/lists/seasons` | `q`, `status_id`, `score_min/max`, `franchise_list_id`, `franchise_id`, `anime_id` |

`/seasons` retorna todas as entradas de animes da biblioteca solicitada, paginadas, preservando `franchise_list_id`. Nas listas de franquias, os filtros selecionam as listas e não truncam as temporadas embutidas. `status_id=none` seleciona entradas sem status. `favorite=1` ou `favorite=0` consulta a marcação pessoal antiga, independente dos favoritos públicos. Nota de lista considera a nota manual, senão a média arredondada das temporadas; nota de temporada considera sua própria entrada.

Animes e franquias também aceitam `genre_ids[]`, `tag_ids[]` e `studio_ids[]`, até 20 IDs distintos por campo. Todos os IDs selecionados devem corresponder; filtros de campos diferentes se somam. Em franquias, gêneros/tags/estúdios podem existir em temporadas diferentes, mas formato, status e estação precisam coincidir em uma mesma temporada. Nomes legados e CSV (`genre/genres`, `tag/tags`, `studio/studios`) continuam aceitos. IDs inexistentes ou indisponíveis retornam resultado vazio, sem acesso adicional.

A busca textual é parcial, ignora caixa conforme o suporte do banco e trata `%`, `_` e `!` literalmente; não pesquisa textos de reviews. `q` pode encontrar títulos de temporadas de uma franquia e apelidos de personagens. Se enviar também `title` ou `name`, ambas as condições serão aplicadas. Intervalos invertidos, IDs malformados, arrays inválidos e ordenações desconhecidas retornam 422.

Consulte as opções antes de montar os seletores:

- `GET /anime/filters`: `types`, `statuses` de exibição, `seasons`, `years`, `sorts`.
- `GET /anime/franchises/filters`: os mesmos campos; anos iniciais das franquias.
- `GET /character/filters`: `genders`, `ages`, `blood_types`, `roles`, `sorts`.
- `GET /anime/lists/filters`: `statuses` pessoais, `visibilities`, `list_sorts`, `season_sorts`.
- `GET /anime/genres`, `/anime/tags`, `/anime/studios`: opções relacionais paginadas e pesquisáveis com `q`, contendo `id/name` e `slug` para gêneros.

As quatro respostas pequenas usam `data` com opções `{value,label}`. As opções vêm apenas do banco local/provider ativo, sem importar ou consultar o provider durante a pesquisa. Conteúdo adulto, tags adultas e opções relacionais não vinculadas a animes acessíveis são omitidos. Não há contagem por opção nem recálculo dinâmico conforme os demais filtros. `/anime/lists/statuses` permanece compatível.

Coleções usam `data/links/meta`, 25 itens por página e links que preservam os filtros. Catálogo ordena por título/nome crescente; bibliotecas, por atualização decrescente. `sort` aceita os valores anunciados nas opções e `order` aceita `asc/desc`. Valores nulos ficam no final, com desempate pelo ID na mesma direção. As regras de privacidade são aplicadas antes de contar e paginar; o perfil alvo bloqueado conserva a resposta 404 existente. As leituras exigem autenticação, conta ativa e permissão, mas não e-mail verificado. `q`, `title` e `name` também consomem o limite compartilhado de buscas, inclusive nos endpoints de coleção e opções.

Exemplos sob `/api/v1`:

```text
GET /anime?q=hero&type=TV&year_from=2020&genre_ids[]=1&sort=score&order=desc
GET /anime/franchises?score_min=8&seasons_min=2&episodes_max=100
GET /character?franchise_id=12&role=MAIN&sort=favourites&order=desc
GET /anime/lists?q=hero&status_id=none&favorite=1
GET /anime/lists/seasons?franchise_list_id=34&score_min=7
```

O frontend deve enviar filtros para a API e usar os totais retornados; filtrar somente a página já carregada não cobre a biblioteca completa. O contrato detalhado e os valores permitidos estão no OpenAPI. Nenhuma migration adicional é necessária para esta entrega.

## Interações sociais

`{kind}` aceita `franchise` para reviews de franquia ou `anime` para reviews de temporada. IDs não são intercambiáveis entre os dois tipos.

| Método e caminho | Comportamento |
| --- | --- |
| `GET /reviews/{kind}/{reviewId}` | Review acessível, autor público, contadores e estado das interações do visitante |
| `GET/POST /reviews/{kind}/{reviewId}/comments` | Listar/criar comentários; corpo de até 2.000 caracteres e marcação de spoiler |
| `PATCH/DELETE /comments/{comment}` | Editar/excluir comentário do próprio autor |
| `POST/DELETE /reviews/{kind}/{reviewId}/like` | Curtir/descurtir de forma idempotente |
| `POST/DELETE /reviews/{kind}/{reviewId}/share` | Registrar/remover compartilhamento interno de uma referência acessível e não privada |
| `POST /reviews/{kind}/{reviewId}/reports` | Denunciar review |
| `POST /comments/{comment}/reports` | Denunciar comentário |
| `POST/DELETE /users/{user}/block` | Bloquear/desbloquear; bloqueio remove follows nos dois sentidos |
| `GET /blocks` | Bloqueios iniciados pelo usuário autenticado |
| `GET /notifications` | Notificações internas, com visibilidade revalidada |
| `PATCH /notifications/{notification}` | Marcar uma notificação própria como lida |
| `GET /moderation/reports` | Fila de denúncias para quem tem `users.manage` |
| `PATCH /moderation/reports/{report}` | Resolver/descartar denúncia e, opcionalmente, ocultar o conteúdo |

Comentários aceitam um único nível de respostas: `parent_id` deve identificar comentário raiz visível na mesma review. Excluir o comentário raiz remove suas respostas. Compartilhamento registra a referência e o contador; não copia texto, não cria postagem em serviço externo e não libera acesso futuro se a review ficar privada. Um feed específico de compartilhamentos fica fora deste MVP.

Bloqueio impede acesso e interação entre as duas contas. Notificações de comentário, curtida e compartilhamento guardam IDs, não cópias do texto. A visibilidade é verificada na entrega e filtrada no banco antes da paginação e dos totais na leitura. Denúncias do mesmo autor para o mesmo alvo são idempotentes. Moderação aceita `status=resolved|dismissed`, `action=hide|none` e exige o motivo administrativo em `reason`.

Textos da API são dados, não HTML confiável. O frontend deve renderizar reviews, comentários, nomes e biografias como texto ou usar sanitização apropriada ao contexto.

### Notificações no aparelho

Web Push para quem ativa em cada aparelho: `GET /me/push` (situação, preferências e aparelhos), `PATCH /me/push/preferences`, `POST /me/push/devices`, `DELETE /me/push/devices/{id}` e `POST /me/push/devices/{id}/test`. `POST /logout` aceita `push_endpoint` para o aparelho parar de receber avisos da conta; sair de todos, trocar a senha ou suspender a conta remove todos.

`PushNotifier` decide quem é avisado e com que texto, `SendPush` confere tudo de novo na fila `push` e `PushSender` entrega ao serviço do aparelho. O endereço do aparelho nunca volta pela API nem vai para o log.

No Windows, o PHP precisa do caminho do `openssl.cnf` para criar as chaves e cifrar. Defina antes de iniciar a API, o worker e os testes (sem ele, os testes de envio são pulados):

```powershell
$env:OPENSSL_CONF = Join-Path (Split-Path (Get-Command php).Source) 'extras\ssl\openssl.cnf'
```

## Importação e execução de workers

`POST /anime/import` e `POST /character/import` exigem permissão de importação e retornam `202` com uma execução. Consulte `GET /imports/{importRun}` e cancele com `DELETE /imports/{importRun}`; apenas o solicitante ainda autorizado pode acessar esses endpoints.

Estados: `queued`, `running`, `completed`, `failed`, `cancelled`. Personagens são processados por página e retomam pelo cursor salvo. O cancelamento não desfaz páginas já importadas; uma página em andamento pode terminar. Retentativas e reexecuções preservam identidade por provider/ID externo. O histórico de execuções é mantido nesta versão, sem expurgo automático.

Depois das migrations, execute processos separados:

```powershell
php artisan queue:work database --queue=push,default --timeout=60 --tries=20
php artisan schedule:work
```

Notificações usam a fila configurada; se ela for diferente de `database`, execute também seu worker. Em produção, supervisione os processos e mantenha `retry_after` acima do timeout do worker. O padrão da fila de banco é 90 segundos.

Os comandos `anime:import`, `character:import` e `anime:import-relations` permanecem disponíveis para operação controlada. O rebuild de franquias e a limpeza de tokens expirados têm agendamento próprio. Coleta em massa e resets periódicos ficam desativados por padrão.

O usuário informou intenção de produto público e ausência de autorização do AniList. Os [termos do provider](https://docs.anilist.co/guide/terms-of-use) e sua compatibilidade com este produto ainda precisam ser esclarecidos antes da publicação. Requisições AniList em ambiente de produção ficam impedidas enquanto `ANILIST_PUBLIC_USE_APPROVED=false`. Não ativar a opção sem resolver a autorização; outra fonte também precisa de avaliação própria. As fontes alternativas (MyAnimeList e TMDB + Wikidata) e a troca que mantém as bibliotecas estão descritas no plano B do catálogo em [PLANS.md](PLANS.md).

## Contrato e compatibilidade

[openapi.json](openapi.json) descreve os endpoints, parâmetros, autenticação e os principais corpos de requisição. Pode ser importado no Postman. Inclui a inicialização de CSRF do Sanctum.

Mudanças em relação ao protótipo analisado:

- Busca vazia retorna `200` com `data: []` e paginação.
- Busca de personagens usa `data`, `links` e `meta`, eliminando `data.data`.
- Importações HTTP retornam `202`, com acompanhamento assíncrono.
- Rotas de franquia aceitam somente ID de franquia, sem alias por ID de anime.
- Seguidores, seguindo e listas passaram a ser paginados.
- `/anime/all` também restringe conteúdo adulto.
- URLs de vídeo/avatar/thumbnail aceitam somente HTTP/HTTPS; fontes YouTube e TikTok precisam corresponder ao domínio declarado.
- Controllers e Requests da implementação antiga de listas, sem rotas e incompatíveis com o esquema atual, foram removidos. O CRUD não utilizado de gêneros também foi removido.

## Testes e migrations

```powershell
php artisan test --compact
php vendor/bin/pint --dirty --format agent
```

O PHPUnit força banco SQLite em memória para a suíte comum. Há um teste opcional que lê somente a configuração PostgreSQL do `.env` local, cria um schema aleatório `favespace_test_*`, aplica migrations nele e o remove ao final, preservando o schema da aplicação:

```powershell
$env:FAVESPACE_TEST_POSTGRES='1'
php artisan test --compact tests/Feature/MigrationSafetyTest.php
Remove-Item Env:FAVESPACE_TEST_POSTGRES
```

O teste de PostgreSQL recusa hosts fora da máquina local. Não é um teste contra dados de produção. A atualização do esquema antigo com dados representativos também é exercitada em conexão SQLite isolada.

A migration histórica que reorganiza listas foi ajustada porque, segundo o usuário, só foi executada localmente: instalações/atualizações ainda não migradas preservam entradas sem franquia e combinam visibilidade de forma conservadora. Seu rollback agora recusa a operação, pois não consegue reconstruir o esquema antigo sem perdas. Ambientes que já aplicaram a migration não a executarão novamente; dados previamente descartados só podem ser recuperados de backup.

Acompanhe decisões, resultados reais e a pendência do provider em [PLANS.md](PLANS.md).

## Favoritos e textos salvos

Todos os caminhos abaixo usam o prefixo `/api/v1` e exigem autenticação. Escritas exigem e-mail verificado e compartilham o limitador social. O catálogo continua exigindo `anime.view`.

| Método e caminho | Comportamento |
| --- | --- |
| `POST/DELETE /anime/{anime}/favorite` | Favoritar/remover anime |
| `POST/DELETE /anime/franchises/{franchise}/favorite` | Favoritar/remover franquia |
| `POST/DELETE /anime/lists/{franchiseList}/favorite` | Favoritar/remover lista acessível public/followers/friends/close_friends, inclusive para seu autor |
| `POST/DELETE /reviews/{kind}/{reviewId}/favorite` | Salvar/remover review privadamente; kind é franchise ou anime |
| `POST/DELETE /comments/{comment}/favorite` | Salvar/remover comentário privadamente |
| `GET /me/favorites/catalog` | Favoritos próprios, filtro type=anime, franchise ou list |
| `GET /me/favorites/texts` | Textos próprios, filtro type=franchise_review, anime_review ou comment |
| `GET/POST /favorite-folders` | Listar/criar pastas privadas |
| `GET/PATCH/DELETE /favorite-folders/{favoriteFolder}` | Consultar/renomear/excluir pasta própria |
| `PATCH /me/favorites/catalog/{catalogFavorite}` | Mover lista favorita com folder_id, ou null para retirar da pasta |
| `DELETE /me/favorites/catalog/{catalogFavorite}` | Remover favorito próprio por ID, mesmo após o alvo ficar inacessível |
| `DELETE /me/favorites/texts/{interaction}` | Remover salvamento próprio por ID, mesmo após o texto ficar inacessível |

Favoritos de catálogo são idempotentes por usuário e alvo. Respostas das ações trazem `favorite_id`, `viewer_favorited` e `favorites_count`; leituras de animes, franquias e listas trazem contador público e estado individual. Uma nova marcação de lista de outro usuário notifica seu autor uma vez. Animes e franquias não emitem essa notificação. O campo pessoal antigo `franchise_lists.favorite` continua independente e seus valores não são convertidos.

Salvar textos usa a interação `kind=favorite`, sem contador público, identidade de outros usuários, pasta ou notificação. A criação retorna o ID da interação como `favorite_id`; a leitura da review/comentário inclui o estado individual quando carregado. Curtidas e compartilhamentos de reviews mantêm seus contadores e contratos. Comentários aceitam exclusivamente favorite nesta entrega.

Somente listas favoritadas podem ser organizadas em pastas próprias. A criação do favorito de lista também aceita `folder_id` opcional. Repetir esse POST mantém a pasta existente; use PATCH para movê-lo. Nome de pasta é obrigatório, aparado nas extremidades, tem até 100 caracteres e é único por proprietário com grafia exata (maiúsculas/minúsculas distintas). Excluir a pasta preserva os favoritos sem pasta.

Em `GET /me/favorites/catalog`, `folder_id=<id>` filtra uma pasta própria e implica `type=list`; `folder_id=0` seleciona listas sem pasta. Combinar uma pasta com outro tipo retorna 422. Favoritos e pastas usam 25 itens por página, ordenados por criação e ID decrescentes. Favoritos usam `data/links/meta`; pastas usam o paginador Laravel com `data` e `total` no nível raiz.

Privacidade, bloqueios nos dois sentidos, conteúdo adulto, provider ativo e ocultação por moderação são reavaliados nas consultas. Itens inacessíveis não entram nos resultados, nos totais paginados nem na contagem de itens de pastas. As referências próprias podem ser removidas por ID sem reabrir acesso ao conteúdo.

## Atualização das relações sociais

As migrations `2026_10_27_002808_*` e `2026_10_27_002809_*` são novas; as migrations sociais anteriores são preservadas. Elas substituem referências polimórficas por FKs explícitas e CHECKs, mantendo IDs, autores, timestamps, respostas e interações. O enum PHP `ReviewInteractionKind` e o banco aceitam like, share e favorite. Sanctum, permissões e notificações mantêm seus próprios relacionamentos polimórficos.

Aliases históricos e nomes completos dos três models conhecidos são convertidos. Tipo desconhecido, duplicação canônica, kind inválido ou referência órfã em comentários/interações interrompe a conversão com diagnóstico, sem descarte silencioso. Denúncias com alvo já ausente preservam sua identificação histórica e ficam com FKs nulas.

Exclusões diretas no banco também removem comentários, respostas, interações e favoritos dependentes. Denúncias usam SET NULL para alvo, denunciante e moderador: motivo, status e identificação histórica permanecem, sem cópia automática do texto. O contrato de moderação mantém `target_type` e `target_id` históricos, com `target=null` quando o conteúdo deixa de existir.

**As migrations até 12/11/2026 foram aplicadas pelo usuário. A migration nova de 16/11/2026 permanece como aplicação operacional separada.** Os testes não executam essa atualização. Para realizá-la posteriormente, faça backup verificável, suspenda escritas HTTP e workers, revise o diagnóstico dos dados antigos e execute `php artisan migrate` (com `--force` no ambiente de produção), sem reset/fresh. Reinicie os processos após confirmar o resultado. A conversão obtém locks no PostgreSQL; a pausa de escritores evita corrida com exclusões/novos registros durante a atualização.

O rollback da conversão é recusado por segurança; use correção por nova migration ou restauração de backup verificado. O rollback de favoritos/pastas também é recusado se houver dados. Não utilize `migrate:fresh` no banco utilizado pela aplicação.

Os testes `SocialReferenceMigrationTest` validam conversão com dados existentes, rejeição de dados inválidos e restrições em SQLite em memória e PostgreSQL temporário. Para incluir PostgreSQL local na suíte:

```powershell
$env:FAVESPACE_TEST_POSTGRES='1'
$env:PAO_DISABLE='1'
php vendor/bin/phpunit --no-coverage --display-warnings
Remove-Item Env:FAVESPACE_TEST_POSTGRES
Remove-Item Env:PAO_DISABLE
```

## Fluxo Git e integração

O monorepo mantém três branches permanentes, main, backend e frontend. As branches backend e frontend partem da main e compartilham toda a árvore do projeto. A API fica em apps/api e a interface futura em apps/web.

Trabalhe na branch da sua área, publique os commits e abra um pull request para main. Integre com merge commit após SQLite, PostgreSQL e Pint passarem. Preserve as branches após o merge. Incorpore origin/main por merge tanto em backend quanto em frontend após cada integração. Inicie a próxima entrega com a árvore de trabalho limpa.

O workflow API executa em pushes e pull requests das três branches, incluindo alterações de frontend. A main deve exigir PR, checks SQLite/PostgreSQL/Pint e resolução das discussões, com force push e exclusão desabilitados.

O rebuild transfere favoritos de franquias absorvidas para seu destino. Duplicatas mantêm a marcação mais antiga por criação e ID. Divisões preservam os favoritos no componente do representante histórico. Transferências e reorganização são transacionais e usam os mesmos locks de franquia que a criação de favoritos.

A importação de personagens usa um job por página, com 20 tentativas por página. O cursor e o próximo job são gravados atomicamente na fila database, que deve usar a mesma conexão do progresso. Mensagens antigas de ImportCatalog encaminham o cursor salvo para o novo job. Reentregas de páginas anteriores são ignoradas. Cada próximo job é liberado após dois segundos.

As notificações sociais usam referências explícitas com SET NULL e preservam seu JSON histórico. A migration preenche referências conhecidas. Registros desconhecidos ou com conteúdo indisponível permanecem armazenados e são excluídos da listagem. Visibilidade é filtrada antes da paginação e dos totais. O contador de comentários representa os comentários e respostas acessíveis ao visitante, respeitando também a raiz.

## Limites, suspensão e auditoria

Os limites por usuário ficam em config/api_limits.php e aceitam variáveis API_READ_PER_MINUTE, API_MEDIA_PER_MINUTE, API_SEARCH_PER_MINUTE, API_WRITE_PER_MINUTE, API_PROFILE_PER_MINUTE, API_MODERATION_PER_MINUTE e API_IMPORT_PER_MINUTE. Vazias ou em zero, valem os padrões; em produção, o compose as repassa do .env. Os padrões são 300 leituras por minuto, 600 capas repassadas para gerar a imagem da tier list (contadas à parte das leituras), 60 buscas adicionais, 60 escritas sociais compartilhadas, 10 alterações adicionais de perfil, 120 escritas administrativas e 5 escritas de importação. Leituras administrativas contam só como leituras. Respostas de limite retornam 429 e Retry-After.

PATCH /api/v1/moderation/users/{user}/suspension recebe suspended booleano e reason obrigatório, aparado e limitado a 1.000 caracteres. Exige users.manage, e-mail verificado e conta ativa. A própria conta e contas admin são protegidas. Repetir o estado atual retorna o estado sem produzir outro evento.

Suspensão revoga tokens e sessões. Login com credenciais corretas de uma conta suspensa retorna 403. O middleware consulta o estado persistido a cada requisição autenticada. Perfil e conteúdo público social da conta ficam ocultos, e suas contribuições deixam de compor contadores públicos. A reativação restaura a elegibilidade de exposição, respeitando privacidade, bloqueios e ocultações individuais.

GET /api/v1/moderation/events lista eventos administrativos com 25 itens por página, ordenados por criação e ID decrescentes. Os filtros user_id e report_id usam identificação histórica e continuam funcionando após exclusões. O filtro action aceita user_suspended, user_reactivated, report_resolved, report_dismissed e content_hidden.

Decisões sobre denúncias exigem reason. Alterações de status e ocultação de conteúdo geram eventos com ator, motivo e estados anterior e posterior. Os registros não copiam o texto do conteúdo. O banco impede alterações e exclusões dos eventos. FKs podem ser anuladas pela exclusão das entidades referenciadas, preservando seus IDs históricos.

As migrations de 10/11/2026 adicionam referências de notificações, suspended_at e moderation_events e já foram aplicadas pelo usuário. Para futuras migrations, a aplicação ao banco da aplicação exige operação separada, com backup verificado e parada coordenada dos workers. O rollback é recusado quando descartaria auditoria, referências sociais ou suspensões ativas. Os testes usam SQLite em memória e schemas PostgreSQL temporários.


## Perfis e cinco audiências de conteúdo

O perfil aceita apenas `public` ou `private`. Perfis públicos podem ser seguidos imediatamente; perfis privados exigem solicitação e aceite. Novos perfis começam públicos. Seguir exige autenticação, e-mail verificado e os limites sociais existentes.

Listas, versões de reviews, históricos de reviews e vídeos usam:

| visibility | Quem acessa | Perfil permitido |
| --- | --- | --- |
| public | Usuários autenticados com as permissões necessárias | Público |
| followers | Seguidores efetivos aprovados | Privado |
| friends | Follows recíprocos | Ambos |
| close_friends | Seguidores incluídos diretamente pelo proprietário | Ambos |
| private | Somente o proprietário | Ambos |

O perfil privado é um requisito adicional de acesso: pedidos pendentes não permitem ler conteúdo, não entram nas contagens e não criam reciprocidade. Amigos próximos não substituem reciprocidade para friends. Comentários e reações herdam o acesso da review, inclusive se seu autor tiver perfil privado. Bloqueio, suspensão, moderação, provider e restrição de conteúdo adulto continuam sendo aplicados.

Fora da audiência do perfil, o cartão básico expõe identidade, visibility, can_view_content, viewer_follows, follows_viewer, viewer_follow_requested, follow_request_id e viewer_is_close_friend. Bio, contadores e listas de relacionamentos exigem acesso ao perfil. Bloqueio e suspensão tornam o perfil indisponível.

### Seguir e administrar seguidores

Todos os caminhos abaixo recebem `/api/v1`:

| Método e caminho | Uso |
| --- | --- |
| POST `/users/{user}/follow` | Follow imediato (200) ou pedido pendente (202) |
| DELETE `/users/{user}/follow` | Deixar de seguir ou cancelar pedido próprio |
| GET `/me/follow-requests?direction=sent\|received` | Pedidos próprios pendentes; padrão received |
| PATCH `/follow-requests/{followRequest}` | Destinatário envia decision=accepted ou declined |
| DELETE `/me/followers/{user}` | Remover um seguidor da própria conta |
| POST `/users/{user}/close-friends` | Incluir um seguidor efetivo na própria lista de amigos próximos |
| GET `/me/close-friends` | Listar integrantes da própria lista |
| DELETE `/close-friends/{membership}` | Participante remove a associação |

O POST de follow mantém message e acrescenta data.status=following/requested e data.follow_request_id (null para vínculo efetivo). Repetições não duplicam pedidos, vínculos ou notificações. Somente o destinatário decide um pedido, e decisões sobre pedidos já encerrados retornam 404. As novas coleções têm 25 itens por página em criação e ID decrescentes.

Solicitações e aceites geram notificações internas revalidadas na entrega e leitura. As referências usam SET NULL e preservam o JSON histórico. Ao encerrar um pedido, sua notificação pendente deixa de aparecer.

Amigos próximos são direcionais e incluídos sem convite, aceite adicional ou notificação de inclusão. O vínculo exige um follow efetivo, garantido por FK com cascata: deixar de seguir ou remover o seguidor também remove a marcação. Os antigos GET `/me/close-friend-invitations` e PATCH `/close-friend-invitations/{membership}` retornam 410; mensagens legadas da fila não emitem convites. Bloqueios apagam follows, pedidos e associações nos dois sentidos. Desbloquear não os restaura. Suspensão preserva vínculos e impede acesso até reativação.

### Alterar a privacidade do perfil

A alteração usa o PUT existente em `/profile/me` e ocorre na mesma transação das conversões:

- Public → private: manter seguidores atuais e converter public para followers em listas, vídeos, todas as versões e configurações dos históricos.
- Private → public: aceitar pedidos pendentes e converter followers para public nesses mesmos registros.

Friends, close_friends e private permanecem inalterados. As conversões preservam IDs, textos, timestamps de conteúdo, interações, versão atual e ocultações administrativas; não criam novas versões de review. As escritas de perfil, conteúdo e relacionamentos usam locks compatíveis. Uma falha reverte a transição inteira.

A API rejeita com 422 public em perfil privado, followers em perfil público e audiências relacionais em vídeos legados sem proprietário. is_public e review_is_public continuam como aliases public/private, com rejeição de conflitos; as demais audiências exigem visibility/review_visibility explícitos. Novas listas e vídeos começam private.

Favoritos, compartilhamentos, textos salvos, históricos e notificações reavaliam os acessos antes de paginar e contar. Conteúdo followers também pode receber as interações permitidas. Listas private não recebem favorito público, e conteúdo efetivamente private não é compartilhável. A remoção própria por ID permanece disponível quando uma referência fica inacessível.

### Formulário da lista e versões

Use `PATCH /anime/lists/{franchiseList}` ou `PATCH /anime/lists/{franchiseList}/seasons/{animeList}` para gravar nota, status e review juntos. O PUT antigo da lista é um alias de compatibilidade. Não há endpoint PUT de review nem escrita independente de seu texto.

```json
{
  "score": 9,
  "status_id": 2,
  "review": "Minha opinião atualizada",
  "review_visibility": "friends",
  "expected_review_id": 42
}
```

Substitua status_id pelo ID real do status pretendido. A gravação é transacional. Texto diferente cria versão; texto idêntico, nota, status ou audiência não criam outra. Texto omitido/null/vazio não remove a review. Sempre que enviar review em uma atualização, envie expected_review_id, com null se não houver versão atual; conflitos retornam 409.

A primeira versão herda a audiência da lista; as seguintes herdam a anterior, salvo escolha explícita. history_visibility pode mudar no mesmo PATCH e usa as cinco audiências, respeitando o perfil. As respostas incluem review_publication_id, version_number e is_current. Feed e resumos usam somente a versão atual acessível, sem selecionar uma antiga quando a atual estiver restrita ou oculta.

Os PATCHes existentes das versões alteram somente a audiência. `/reviews/{kind}/{reviewId}` lê/interage com uma versão específica. O histórico completo é paginado e sua audiência também é exigida nas URLs diretas das versões antigas.

Criar ou selecionar explicitamente Completed em uma franquia exige review preenchida; temporadas têm review opcional. Legado concluído sem review retorna needs_review=true e permite editar outros campos. Excluir a versão atual de uma franquia Completed retorna 422. Outros casos deixam a publicação sem versão atual, sem promover uma antiga.

### Conversão dos dados existentes

A migration de 16/11/2026 preserva public nos perfis públicos e transforma os demais em private. Follows de perfis públicos continuam efetivos. Nos perfis antigos friends, preserva os seguidores anteriormente elegíveis por reciprocidade ou associação aceita; nos antigos close_friends, apenas seguidores com associação aceita. Nos antigos private, os follows viram pedidos pendentes. Outros follows sem acesso anterior também viram pedidos, preservando participantes e data de origem. Nenhum vínculo de follow é criado a partir de uma marcação antiga.

As associações antigas de amigos próximos só permanecem se aceitas e ligadas a follow efetivo preservado. As demais são encerradas, anulando referências das notificações sem apagar seu JSON. As quantidades convertidas são registradas no log da migration. Conteúdo public dos perfis convertidos para private passa a followers, incluindo todas as versões e históricos.

SQLite reconstrói as tabelas de audiência preservando FKs, índices, triggers e sequências de IDs; PostgreSQL adapta as restrições em transação com locks. Ambos garantem enum, unicidade, referências e cascatas. O rollback destrutivo é recusado. Aplicação ao banco da aplicação permanece uma operação separada: backup verificável, pausa dos escritores/workers, migrate sem reset e reinício coordenado. As migrations anteriores permanecem intactas.

## Mailpit e validação de integração

Na raiz do repositório:

```powershell
docker compose -f compose.mailpit.yml up -d
```

O [Mailpit](https://mailpit.axllent.org/docs/install/docker/) captura e-mails localmente. A configuração SMTP usa 127.0.0.1:1025 sem credenciais; a interface está na porta 8025. Ambas ficam restritas ao loopback. O .env.example já usa MAIL_MAILER=smtp e MAIL_PORT=1025. Envio a caixas reais exige provedor SMTP posterior.

Depois da aplicação operacional das novas migrations, execute em apps/api:

```powershell
php artisan config:clear
php artisan queue:work database --sleep=1 --tries=20 --timeout=60
```

O retry_after da fila database permanece 90 segundos. Cadastro e reenvio usam o link assinado da API para verificação; recuperação usa FRONTEND_URL/reset-password. Sem worker, as mensagens aguardam na tabela jobs.

A suíte SMTP usa um SQLite temporário e destinatário exclusivo, processa a fila e consulta a API do Mailpit sem apagar mensagens de outros testes:

```powershell
$env:FAVESPACE_TEST_MAILPIT='1'
$env:FAVESPACE_TEST_POSTGRES='1'
$env:PAO_DISABLE='1'
php vendor/bin/phpunit --no-coverage --display-warnings
```

O CI SQLite também executa a integração SMTP. O CI PostgreSQL inclui conversão com dados antigos, referências, restrições e concorrência da lista, sempre em schema temporário.

### Coleção Postman com dados descartáveis

A coleção está em `tests/Fixtures/backend.postman_collection.json`. Ela testa Bearer tokens, o formulário completo, aprovação de follows, perda de acesso e sessão Sanctum com cookies/CSRF. Execute em um terminal exclusivo configurado para um SQLite novo; o seeder recusa outros ambientes/caminhos:

```powershell
$env:APP_ENV='testing'
$env:DB_CONNECTION='sqlite'
$env:DB_URL=''
$env:DB_DATABASE=Join-Path $env:TEMP ('favespace_integration_' + [guid]::NewGuid().ToString('N') + '.sqlite')
New-Item -ItemType File -Path $env:DB_DATABASE | Out-Null
$env:CACHE_STORE='array'
$env:SESSION_DRIVER='database'
$env:QUEUE_CONNECTION='database'
$env:DB_QUEUE_CONNECTION='sqlite'
$env:ANIME_PROVIDER='jikan'
$env:MAIL_MAILER='array'
php artisan migrate --force --no-interaction
php artisan db:seed --class=FrontendIntegrationSeeder --force --no-interaction
$env:APP_ENV='local'
php artisan serve --host=127.0.0.1 --port=8099 --no-reload
```

O seeder imprime owner_id, list_id, member_id e completed_status_id. Use esses valores em outro terminal na mesma pasta:

```powershell
postman collection run tests/Fixtures/backend.postman_collection.json --env-var 'base_url=http://127.0.0.1:8099' --env-var 'owner_id=1' --env-var 'list_id=1' --env-var 'member_id=2' --env-var 'completed_status_id=2' --bail --no-report-events --reporters cli
```

Os IDs acima são exemplos; substitua pelos impressos. Cada execução da coleção exige fixtures novos. APP_ENV=local no servidor permite testar a proteção CSRF real, enquanto o seeder exige testing. Credenciais de teste estão limitadas a essa base descartável. Encerre o servidor ao terminar. As migrations e os seeds desse procedimento não usam o banco da aplicação.


## Homologação da API com Docker

O contrato do frontend é atendido pelo projeto Compose `favespace-api-test`, independente do `favespace-web`. O serviço `api` oferece HTTP em `api:8080` na rede externa `favespace-test`; PHP-FPM fica em um serviço privado separado. Não há porta da API ou do PostgreSQL publicada no host. O worker e o scheduler usam a mesma imagem PHP 8.5 e o mesmo PostgreSQL da aplicação. Apenas a API participa da rede do frontend; os processos PHP possuem uma rede de saída própria para acessar providers, sem expor serviços.

### Preparação inicial na VM

Requer Docker Engine Linux, Compose e Git; não requer PHP, Composer ou Node no host. Use um checkout atualizado da `backend` (ou uma branch já sincronizada com esta entrega). O frontend pode permanecer em outra pasta e outro projeto Compose. Execute na raiz do checkout da API:

```bash
docker build --target runtime -t favespace-api:test apps/api
umask 077
cp -n apps/api/.env.staging.example apps/api/.env.staging
chmod 600 apps/api/.env.staging
```

Gere as três credenciais uma única vez e copie os valores para as linhas correspondentes de `apps/api/.env.staging`. O comando abaixo apenas imprime os valores; não substitui nenhum arquivo existente:

```bash
docker run --rm --entrypoint php favespace-api:test -r 'echo "APP_KEY=base64:".base64_encode(random_bytes(32)).PHP_EOL; echo "FAVESPACE_DB_PASSWORD=".bin2hex(random_bytes(32)).PHP_EOL; echo "FAVESPACE_DB_ADMIN_PASSWORD=".bin2hex(random_bytes(32)).PHP_EOL;'
```

Mantenha a APP_KEY entre reinicializações e atualizações e inclua o arquivo de ambiente no backup protegido. Não use a chave, senhas ou banco do ambiente local/preview. O arquivo é ignorado pelo Git e pelo build Docker. As credenciais são injetadas na execução, não incluídas na imagem. O Compose recusa credenciais ausentes e o entrypoint recusa APP_KEY inválida. Não use `docker compose config` sem `--quiet` em logs compartilhados, pois a saída completa contém variáveis resolvidas.

O padrão atende ao acesso por túnel SSH em `http://localhost:8080`: `APP_ENV=staging`, debug desativado, URLs e origem CORS iguais à origem externa, domínio de cookie host-only, cookies HTTP e SameSite=lax. Se mudar a porta externa, ajuste `FAVESPACE_PUBLIC_URL` e `FAVESPACE_STATEFUL_DOMAINS` no arquivo. A rede pode ser selecionada por `FAVESPACE_TEST_NETWORK`; mantenha `favespace-test` para o frontend padrão.

```bash
docker network inspect favespace-test >/dev/null 2>&1 || docker network create favespace-test
docker compose --env-file apps/api/.env.staging -f apps/api/compose.yaml config --quiet
docker compose --env-file apps/api/.env.staging -f apps/api/compose.yaml build php api db

# Inicializar somente os serviços de persistência, ainda sem escritores da aplicação
docker compose --env-file apps/api/.env.staging -f apps/api/compose.yaml up -d --wait db mailpit

# Execução deliberada, uma vez por release; não ocorre no entrypoint
docker compose --env-file apps/api/.env.staging -f apps/api/compose.yaml run --rm artisan php artisan migrate --force --no-interaction
docker compose --env-file apps/api/.env.staging -f apps/api/compose.yaml run --rm artisan php artisan db:seed --class=DatabaseSeeder --force --no-interaction

docker compose --env-file apps/api/.env.staging -f apps/api/compose.yaml up -d --wait php api worker scheduler reverb
docker compose --env-file apps/api/.env.staging -f apps/api/compose.yaml ps
```

O PostgreSQL 17 usa volume exclusivo deste projeto. Sua inicialização cria uma role de aplicação sem superusuário, sem criação de bancos/roles, proprietária apenas do banco de homologação; a senha administrativa fica somente no container do banco. A inicialização só ocorre em volume novo: alterar senhas no arquivo não altera as senhas de um PostgreSQL já inicializado. Não aponte para volumes de outro ambiente nem use `down -v` durante atualizações. O serviço Artisan pertence ao profile tools e não fica em execução permanente.

Os seeders normais criam permissões, status, tipos/fontes de vídeos e a citação operacional descrita abaixo, quando o personagem correspondente já existe; não criam contas padrão, personagens/animes incompletos ou credenciais de fixture. Cadastre uma conta pelo frontend e valide o e-mail no Mailpit. Importações em massa continuam desativadas. A configuração do provider não concede autorização de uso público; esta entrega é homologação privada pelo túnel, sem publicação pública ou infraestrutura TLS.

### Verificação e e-mail

Após iniciar o frontend conforme seu DEPLOYMENT.md:

```bash
curl -i -H 'Accept: application/json' http://localhost:8080/api/v1/user
curl -i http://localhost:8080/sanctum/csrf-cookie

docker compose --env-file apps/api/.env.staging -f apps/api/compose.yaml exec api wget -qO- http://127.0.0.1:8080/up
docker compose --env-file apps/api/.env.staging -f apps/api/compose.yaml logs --tail=100 worker
```

Sem sessão, `/api/v1/user` deve retornar 401 JSON; `/sanctum/csrf-cookie` deve retornar 204 com XSRF-TOKEN e cookie da sessão. O healthcheck HTTP passa pelo Laravel, e o PHP tem ping próprio do FPM. O worker usa a fila database com timeout de 60 segundos, inferior à reserva de 90 segundos; a parada aguarda até 90 segundos. Sessões, cache, locks e jobs ficam no PostgreSQL. `storage` tem volume compartilhado para arquivos da aplicação e manutenção. Cada processo gera seu próprio cache de configuração ao iniciar; não há geração de chave ou migration automática.

O serviço `reverb` (Laravel Reverb) entrega as mensagens privadas em tempo real. Ele só participa da rede privada: o navegador chega por WebSocket em `/app/`, que o Nginx da web passa ao da API e este ao Reverb. A publicação (`/apps/`) não é exposta. O segredo deriva da `APP_KEY`, sem variável nova no `.env.staging`. Os avisos levam só números (conversa, mensagem e tipo), nunca o texto. Com o serviço parado, o envio continua e as telas voltam à consulta de 5 em 5 segundos. Sem a extensão uv, o limite é de 900 conexões (`REVERB_APP_MAX_CONNECTIONS`). Para desligar, use `BROADCAST_CONNECTION=null` na API.

Em desenvolvimento, defina `BROADCAST_CONNECTION=reverb` no `.env` e execute `php artisan reverb:start` (porta 8078) ao lado da API.

O SMTP de homologação é o Mailpit deste Compose, acessível internamente como `mailpit:1025`. Não entrega e-mails pela internet. A caixa web está limitada a `127.0.0.1:8026` da VM, configurável por `FAVESPACE_MAILPIT_PORT`; mensagens são persistidas em volume separado. Acrescente `-L 8026:127.0.0.1:8026` ao túnel SSH para abrir `http://localhost:8026`. Confirme cadastro, entrega da verificação pelo worker, abertura do link, login por cookies, PATCH da lista e restauração da sessão no navegador.

O proxy preserva Host com a porta, Origin, cookies e CSRF sem reescrever `/api` ou `/sanctum`. No cenário HTTP inicial, as URLs usam Host e a configuração externa, sem confiar em headers X-Forwarded de origens arbitrárias. O endereço percebido pela API é o proxy do frontend; autenticação/conta usa os limitadores existentes. TLS público, recuperação do IP real e proxies confiáveis precisam ser configurados conforme a infraestrutura real antes de mudar esse cenário.

### Atualizações e backup

Antes de atualizar, faça backup do banco, do ambiente com APP_KEY e dos arquivos no volume application_storage. Exemplo de dump do banco, na raiz do repositório:

```bash
(umask 077 && docker compose --env-file apps/api/.env.staging -f apps/api/compose.yaml exec -T db sh -c 'pg_dump -U "$POSTGRES_USER" -d "$POSTGRES_DB" -Fc' > "favespace-staging-$(date +%Y%m%d-%H%M%S).dump")
```

Os parênteses limitam o `umask 077` ao dump. Se ele valesse para a sessão inteira, o `git pull` seguinte gravaria os arquivos atualizados só com leitura para o dono; o build Docker preserva essas permissões, e o PHP, que roda como `www-data`, deixa de ler a configuração (`Failed opening required .../config/services.php`). Para corrigir um checkout afetado, na raiz do repositório: `umask 022`, `git ls-files -z | xargs -0 chmod a+r`, `find apps -type d ! -perm -o=x -exec chmod a+rx {} +` e reconstruir as imagens. Os arquivos não versionados, como `.env.staging` e os dumps, continuam protegidos.

Pare os escritores antes de migrations: pause o frontend/acesso de testes e execute `stop api php worker scheduler reverb` neste Compose. Atualize o checkout com fast-forward e reconstrua `php api db`, sem remover volumes. Execute as migrations e os seeders controlados pelo serviço Artisan, então recrie `php api worker scheduler reverb` com `up -d --wait --force-recreate`. Reiniciar os processos recarrega código e configurações. Confirme os healthchecks, jobs falhos e os fluxos de autenticação. Um rollback de imagem não desfaz migrations; preserve o dump e siga a compatibilidade das migrations.

O projeto não usa bind mounts de código e pode coexistir com outros projetos Docker na VM RHEL. As imagens PHP e HTTP executam sem root; o servidor HTTP tem filesystem somente leitura e capabilities removidas. O banco e o Mailpit usam seus volumes próprios. A validação local em Docker Linux não substitui a instalação na VM e o teste pelo túnel SSH.


Validação desta entrega (18/11/2026): imagens Linux e Compose aprovados, instalação completa em PostgreSQL exclusivo, role sem privilégios administrativos, worker entregando mensagens no Mailpit e 19 verificações HTTP reais. Login e formulário de lista também passaram no navegador através do Nginx do frontend, incluindo persistência de nota/review/versão e sessão após recriar o PHP. O CI possui o job Docker staging com instalação e teste HTTP em containers descartáveis. Não foi efetuada instalação na VM RHEL nem configuração de acesso público HTTPS.


## Tiers pessoais, biblioteca e reviews de personagens

Cada usuário possui escalas independentes para `franchise`, `anime` e `character`. Os padrões são S ≥ 9, A ≥ 8, B ≥ 7, C ≥ 6, D ≥ 5, E ≥ 4 e F ≥ 0, com nota máxima 10 e uma casa decimal. Assim, 4 pertence a E e 5 a D. A nota do provider permanece separada da classificação pessoal.

Consulte `GET /api/v1/me/tier-settings/{category}` antes de configurar ou ordenar. A resposta contém `revision` e `tiers` (ID, nome, `minimum_score` e `rank`). `PUT` no mesmo endereço substitui a escala inteira: envie `expected_revision` e `tiers`, na ordem da maior para a menor faixa, mantendo o ID das definições existentes e omitindo o ID de novas definições. Os limites inferiores precisam ser distintos e incluir zero. Configuração ou ordenação desatualizada retorna 409. Não é permitido excluir uma definição usada manualmente: transfira essas entradas antes (422).

Os formulários das listas de franquias, temporadas e personagens aceitam `tier_mode` e `tier_id`. No modo `automatic`, a nota determina o tier; sem nota não há classificação. Franquias usam a nota efetiva (manual ou média arredondada das temporadas). Alterar uma temporada também recalcula o tier automático da franquia. No modo `manual`, escolha um tier da própria categoria; mudanças de nota ou faixas preservam a escolha até retornar explicitamente a `automatic`. Neste retorno, omita `tier_id` ou envie null. Enviar somente um `tier_id` válido seleciona o modo manual.

As respostas incluem `tier`, `tier_id`, `tier_mode` e `tier_position`. As bibliotecas aceitam `tier_id` e `sort=tier&order=asc`: melhores tiers primeiro, depois posição e ID. `desc` inverte somente a ordem das faixas. Entradas sem tier ficam ao final nas duas direções. Novas entradas e transferências entram no final do destino. Para mover uma entrada, use `PATCH /api/v1/me/tier-settings/{category}/items/{entry}/position` com `expected_revision` e `before_id` (outro item do mesmo tier) ou null (final). Não é necessário enviar a biblioteca inteira.

### Biblioteca de personagens

- `GET/POST /api/v1/character/lists`: consultar ou adicionar à própria biblioteca.
- `GET /api/v1/character/users/{user}/lists`: entradas acessíveis de outro usuário.
- `PATCH/DELETE /api/v1/character/lists/{characterList}`: editar ou remover entrada própria.
- `GET /api/v1/character/lists/{characterList}/history/reviews`: histórico acessível.
- `PATCH/DELETE /api/v1/character/lists/{characterList}/reviews/{review}`: alterar somente a audiência de uma versão ou excluí-la explicitamente.

Para adicionar, somente `character_id` é obrigatório. `score`, tier e review são opcionais em todas as operações. A audiência inicial é `private`; as cinco audiências existentes respeitam o perfil, os follows efetivos, bloqueios, suspensão e disponibilidade do catálogo. Abrir/fechar o perfil também converte as audiências das entradas e versões de personagens. Consultas têm 25 itens por página; aceitam `q` (nome/apelido), `score_min`, `score_max`, `visibility`, `franchise_id`, `tier_id`, `sort` (`name`, `score`, `tier`, `created_at`, `updated_at`) e `order`. Filtros e regras de acesso são aplicados antes de contar e paginar. As opções de ordenação estão em `library_sorts` de `/character/filters`.

Nota, tier, review, `review_visibility` e `history_visibility` são gravados na mesma transação. Ao enviar `review` em uma atualização, envie `expected_review_id` com o ID atual ou null quando não existir; conflito retorna 409 e não altera os demais campos. Texto diferente cria versão; texto idêntico, omitido, null ou vazio não apaga nem duplica a review. Alterar somente nota, tier ou audiência também não cria versão. A exclusão da versão atual deixa a entrada sem review, sem promover versão antiga. Publicação estável, versão e `is_current` seguem o contrato das listas existentes.

O tipo `character` passa a ser aceito em `/reviews/{kind}/{reviewId}` e nos endpoints associados de comentários, curtidas, compartilhamentos, denúncias e salvamentos privados. Interações ficam vinculadas à versão; salvamentos não geram contador público nem notificação. `/me/favorites/texts?type=character_review` lista os textos acessíveis. Notificações e denúncias conservam o contrato histórico; excluir conteúdo não apaga a identificação histórica da denúncia. O feed dos follows inclui `type=character_review_update`, com `id` da entrada, `character`, nota e identificação da versão no item, quando a review atual é publicada/atualizada e está acessível. Mudanças isoladas de nota ou tier não produzem essa atividade. As atividades de franquias existentes são preservadas.

Todas as rotas exigem autenticação; escritas exigem e-mail verificado e os limitadores existentes. Configuração e reordenação pertencem exclusivamente ao proprietário.

### Citações operacionais

`GET /api/v1/character/{character}/quotes` retorna citações paginadas do personagem disponível, com `text`, `language` e `is_spoiler`. O frontend pode esconder visualmente spoilers até a revelação. Administração: `GET/POST /api/v1/moderation/character-quotes` e `PATCH/DELETE /api/v1/moderation/character-quotes/{quote}`, com a permissão `character.quotes.manage`, inicialmente exclusiva de administradores. Não há curtidas ou ranking de citações.

`CharacterQuoteSeeder`, incluído no `DatabaseSeeder` e na imagem de produção, vincula o texto abaixo a `source=anilist`, `external_id=88573`, sem depender do ID interno ou de busca por nome. Idioma `pt-BR`, spoiler **desativado**:

> Então eu morro, se for para você viver.\
> Eu sofro, se for para você não sofrer.

A quebra de linha é preservada. Se Subaru não estiver importado, o seeder emite aviso e não cria personagem nem chama o provider. Após importar por um fluxo autorizado, execute `php artisan db:seed --class=CharacterQuoteSeeder --force`. Reexecuções não duplicam o registro nem sobrescrevem edições administrativas. Seeders de integração continuam fora da imagem Docker.

### Atualização operacional desta entrega

As duas migrations de 30/11/2026 criam as escalas/biblioteca/citações e ampliam as referências sociais explícitas. Notas existentes começam automáticas, preservando IDs, timestamps, textos e referências. SQLite e PostgreSQL são suportados, com reconstrução de CHECKs/índices/triggers quando necessária. O rollback é recusado para impedir descarte dos novos dados.

As migrations **não foram aplicadas ao banco da aplicação** durante o desenvolvimento. Antes de aplicá-las, faça backup verificado e coordene a parada dos escritores/workers conforme o procedimento de homologação acima. Execute migrations e seeders deliberadamente e reinicie os processos. A coleção Postman foi ampliada com escalas, biblioteca opcional e versionamento/interações de personagens. As telas do frontend não fazem parte desta entrega.
