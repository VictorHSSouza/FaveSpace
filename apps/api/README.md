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
| `CACHE_STORE` | `database` | Cache compartilhado para limites e locks; não usar `array` entre workers reais |
| `ANILIST_REQUESTS_PER_MINUTE` | `30` | Orçamento compartilhado de chamadas ao AniList; respeita também o cooldown de `Retry-After` |
| `ANIME_BULK_IMPORT_ENABLED` | `false` | Habilita os agendamentos de coleta e reinicialização de importações |
| `ANILIST_PUBLIC_USE_APPROVED` | `false` | Registro operacional de que o uso público foi esclarecido/autorizado; não concede autorização por si só |

Para produção, configure `APP_ENV=production`, `APP_DEBUG=false`, HTTPS, `SESSION_SECURE_COOKIE=true`, origens permitidas e `SESSION_DOMAIN` conforme o domínio real. Use SMTP/provedor de e-mail próprio; o desenvolvimento local usa o SMTP do Mailpit, conforme a seção de preparação do backend. O frontend deve existir em `FRONTEND_URL/reset-password` para receber o link de recuperação.

## Autenticação do site e dos futuros clientes

Para a SPA própria, mantenha site e API sob domínios compatíveis com a autenticação stateful do Sanctum:

1. Faça `GET /sanctum/csrf-cookie` com credenciais habilitadas no cliente HTTP.
2. Faça `POST /api/v1/login` ou `/register`, enviando o cookie e o valor de `XSRF-TOKEN`, decodificado, no header `X-XSRF-TOKEN`.
3. Continue enviando cookies e CSRF nas operações de escrita. O login de uma requisição stateful cria/regenera a sessão e não devolve um Bearer token.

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

Conteúdo adulto identificado pelo catálogo é restringido por flag e gênero: listagens, busca, acesso direto, relações, listas, vídeos e interações não devem contornar a regra. Franquias com membros adultos são ocultadas como um todo. Personagens vinculados exclusivamente a animes restritos também são ocultados. Isso não substitui denúncia e moderação de conteúdo criado por usuários.

Coleções usam páginas de 25 itens, com `?page=2`. As leituras de listas retornam somente a versão atual acessível da review e até 10 notas recentes por relação. Para consultar o histórico completo, use:

- `GET /anime/lists/{franchiseList}/history/reviews` ou `/history/scores`.
- `GET /anime/lists/{franchiseList}/seasons/{animeList}/history/reviews` ou `/history/scores`.

As mesmas regras de proprietário, visibilidade e vínculo entre lista e temporada são aplicadas nesses endpoints. Atualizar uma temporada atualiza a data da lista para o feed. O feed representa o estado recente das listas seguidas acessíveis ao visitante; não é um histórico imutável de eventos.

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

## Importação e execução de workers

`POST /anime/import` e `POST /character/import` exigem permissão de importação e retornam `202` com uma execução. Consulte `GET /imports/{importRun}` e cancele com `DELETE /imports/{importRun}`; apenas o solicitante ainda autorizado pode acessar esses endpoints.

Estados: `queued`, `running`, `completed`, `failed`, `cancelled`. Personagens são processados por página e retomam pelo cursor salvo. O cancelamento não desfaz páginas já importadas; uma página em andamento pode terminar. Retentativas e reexecuções preservam identidade por provider/ID externo. O histórico de execuções é mantido nesta versão, sem expurgo automático.

Depois das migrations, execute processos separados:

```powershell
php artisan queue:work database --timeout=60 --tries=20
php artisan schedule:work
```

Notificações usam a fila configurada; se ela for diferente de `database`, execute também seu worker. Em produção, supervisione os processos e mantenha `retry_after` acima do timeout do worker. O padrão da fila de banco é 90 segundos.

Os comandos `anime:import`, `character:import` e `anime:import-relations` permanecem disponíveis para operação controlada. O rebuild de franquias e a limpeza de tokens expirados têm agendamento próprio. Coleta em massa e resets periódicos ficam desativados por padrão.

O usuário informou intenção de produto público e ausência de autorização do AniList. Os [termos do provider](https://docs.anilist.co/guide/terms-of-use) e sua compatibilidade com este produto ainda precisam ser esclarecidos antes da publicação. Requisições AniList em ambiente de produção ficam impedidas enquanto `ANILIST_PUBLIC_USE_APPROVED=false`. Não ativar a opção sem resolver a autorização; outra fonte também precisa de avaliação própria.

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
| `POST/DELETE /anime/lists/{franchiseList}/favorite` | Favoritar/remover lista acessível public/friends/close_friends, inclusive para seu autor |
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

**As migrations anteriores foram aplicadas pelo usuário. As duas migrations de 12/11/2026 continuam como etapa operacional separada.** Os testes não executam essa atualização. Para realizá-la posteriormente, faça backup verificável, suspenda escritas HTTP e workers, revise o diagnóstico dos dados antigos e execute `php artisan migrate` (com `--force` no ambiente de produção), sem reset/fresh. Reinicie os processos após confirmar o resultado. A conversão obtém locks no PostgreSQL; a pausa de escritores evita corrida com exclusões/novos registros durante a atualização.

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

Os limites por usuário ficam em config/api_limits.php e aceitam variáveis API_READ_PER_MINUTE, API_SEARCH_PER_MINUTE, API_WRITE_PER_MINUTE, API_PROFILE_PER_MINUTE, API_MODERATION_PER_MINUTE e API_IMPORT_PER_MINUTE. Os padrões são 120 leituras por minuto, 30 buscas adicionais, 30 escritas sociais compartilhadas, 10 alterações adicionais de perfil, 20 operações administrativas e 5 escritas de importação. Leituras administrativas também consomem o limite administrativo. Respostas de limite retornam 429 e Retry-After.

PATCH /api/v1/moderation/users/{user}/suspension recebe suspended booleano e reason obrigatório, aparado e limitado a 1.000 caracteres. Exige users.manage, e-mail verificado e conta ativa. A própria conta e contas admin são protegidas. Repetir o estado atual retorna o estado sem produzir outro evento.

Suspensão revoga tokens e sessões. Login com credenciais corretas de uma conta suspensa retorna 403. O middleware consulta o estado persistido a cada requisição autenticada. Perfil e conteúdo público social da conta ficam ocultos, e suas contribuições deixam de compor contadores públicos. A reativação restaura a elegibilidade de exposição, respeitando privacidade, bloqueios e ocultações individuais.

GET /api/v1/moderation/events lista eventos administrativos com 25 itens por página, ordenados por criação e ID decrescentes. Os filtros user_id e report_id usam identificação histórica e continuam funcionando após exclusões. O filtro action aceita user_suspended, user_reactivated, report_resolved, report_dismissed e content_hidden.

Decisões sobre denúncias exigem reason. Alterações de status e ocultação de conteúdo geram eventos com ator, motivo e estados anterior e posterior. Os registros não copiam o texto do conteúdo. O banco impede alterações e exclusões dos eventos. FKs podem ser anuladas pela exclusão das entidades referenciadas, preservando seus IDs históricos.

As migrations de 10/11/2026 adicionam referências de notificações, suspended_at e moderation_events e já foram aplicadas pelo usuário. Para futuras migrations, a aplicação ao banco da aplicação exige operação separada, com backup verificado e parada coordenada dos workers. O rollback é recusado quando descartaria auditoria, referências sociais ou suspensões ativas. Os testes usam SQLite em memória e schemas PostgreSQL temporários.


## Preparação do backend — audiências e reviews

`visibility` aceita `public`, `friends`, `close_friends` e `private`. Public exige autenticação e permissões. Friends admite follows recíprocos ou integrantes aceitos da lista de amigos próximos do autor. Close friends admite somente integrantes aceitos; private admite somente o dono. Suspensão, bloqueios, moderação, provider e restrição de conteúdo adulto continuam sendo aplicados.

Amigos próximos são direcionais: se A convida B e B aceita, B entra na audiência de A. Isso não inclui A na audiência de B e não cria follow. As associações e os convites são privados; uma pessoa pode sair da audiência, e seu proprietário pode removê-la. Bloqueio remove follows e associações nos dois sentidos; desbloqueio não restaura esses vínculos. Suspensão preserva as associações, mas desabilita o acesso até reativação.

A audiência do perfil limita listas, reviews e vídeos. A audiência da lista limita suas reviews. Cada versão pode restringir ainda mais o acesso. A leitura de versões históricas também exige a audiência `history_visibility`; a atual não depende dessa configuração. As condições são intersectadas, sem sobrescrever as preferências dos filhos. Comentários e reações seguem a audiência da review, inclusive quando seu autor tem perfil restrito. Fora da audiência do perfil, o cartão básico mostra nome, username, avatar e estado do relacionamento, omitindo bio, contadores e conteúdo. Bloqueios e suspensão tornam o perfil indisponível.

`is_public` e `review_is_public` permanecem como aliases legados para public/private. Sua combinação conflitante com visibility/review_visibility retorna 422. As respostas derivam `is_public` da audiência armazenada; esse booleano não substitui a avaliação do acesso efetivo. Perfis antigos permanecem public; os demais registros preservam seus valores anteriores. Novas listas/vídeos começam private.

### Convites

Todos os caminhos abaixo recebem o prefixo `/api/v1`. Escritas exigem e-mail verificado e o limite social compartilhado.

| Método e caminho | Uso |
| --- | --- |
| POST `/users/{user}/close-friends` | Convidar para a própria audiência; repetição não duplica convite/notificação |
| GET `/me/close-friends` | Integrantes aceitos da própria audiência |
| GET `/me/close-friend-invitations?direction=sent\|received` | Convites pendentes; padrão received |
| PATCH `/close-friend-invitations/{membership}` | Destinatário envia `decision=accepted` ou `declined` |
| DELETE `/close-friends/{membership}` | Participante cancela, remove ou sai |

As coleções retornam 25 itens por página em criação e ID decrescentes. A notificação interna do convite fica acessível enquanto o convite estiver pendente e disponível. Aceitar concede acesso apenas no sentido proprietário → integrante.

Favoritos de listas e compartilhamentos admitem alvos acessíveis friends/close_friends e mantêm a audiência original. Listas private não recebem favorito público, e conteúdo efetivamente privado não pode ser compartilhado. Salvar textos continua privado. As referências persistem após perda de acesso, mas ficam fora dos resultados e totais; o próprio usuário ainda pode removê-las por ID.

### Formulário da lista e versões

Use `PATCH /anime/lists/{franchiseList}` ou `PATCH /anime/lists/{franchiseList}/seasons/{animeList}` para gravar nota, status e review juntos. O PUT antigo da lista é um alias de compatibilidade. Não há endpoint PUT de review nem endpoint independente para escrever seu texto.

```json
{
  "score": 9,
  "status_id": 2,
  "review": "Minha opinião atualizada",
  "review_visibility": "friends",
  "expected_review_id": 42
}
```

O exemplo de status_id deve ser substituído pelo ID real de Completed. Todos os campos são validados e gravados na mesma transação. Texto diferente cria outra versão, preservando comentários, interações e denúncias na anterior. Texto idêntico, nota, status ou audiência não criam versões. Texto omitido, null ou vazio não remove a review; a exclusão continua explícita. Sempre que enviar review em uma atualização, envie expected_review_id, com null se não houver versão atual. Conflitos retornam 409 e exigem recarregar a lista.

A primeira versão herda a audiência da lista; as seguintes herdam a anterior, salvo escolha explícita. history_visibility pode ser atualizado no mesmo PATCH. Histórico novo herda a audiência inicial da lista; os históricos convertidos começam public, mantendo as restrições individuais antigas. As respostas incluem review_publication_id, version_number e is_current. Feed e resumos usam somente a versão atual acessível, sem escolher uma versão antiga quando a atual estiver privada/oculta.

O PATCH existente em `/anime/lists/{franchiseList}/reviews/{review}` e seu equivalente de temporada altera somente a audiência da versão (`visibility`, com `is_public` como alias legado). `/reviews/{kind}/{reviewId}` continua lendo/interagindo com uma versão específica. O histórico completo é paginado nos caminhos existentes e revalida a audiência também nas leituras diretas.

Criar ou selecionar explicitamente Completed em uma lista de franquia exige review preenchida após aplicar o formulário. Temporadas têm review opcional. Listas antigas concluídas sem review retornam needs_review=true e permitem editar outros campos. Excluir a atual de uma franquia Completed retorna 422; em outros casos, a exclusão deixa a publicação sem versão atual e preserva as antigas, sem promover outra silenciosamente.

As migrations `2026_11_12_175747_add_audiences_and_close_friends` e `2026_11_12_175749_create_review_publications` preservam os registros existentes e instalam FKs, unicidade e restrições em SQLite/PostgreSQL. O banco rejeita audiência inválida, autoassociação e versão vinculada à publicação/lista errada. Rollback destrutivo é recusado. A aplicação ao banco da aplicação exige backup verificado, pausa de escritores/workers, `php artisan migrate --no-interaction` e reinício coordenado; não executar reset/fresh.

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

A coleção está em `tests/Fixtures/backend.postman_collection.json`. Ela testa Bearer tokens, o formulário completo, convites, perda de acesso e sessão Sanctum com cookies/CSRF. Execute em um terminal exclusivo configurado para um SQLite novo; o seeder recusa outros ambientes/caminhos:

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

O seeder imprime list_id, member_id e completed_status_id. Use esses valores em outro terminal na mesma pasta:

```powershell
postman collection run tests/Fixtures/backend.postman_collection.json --env-var 'base_url=http://127.0.0.1:8099' --env-var 'list_id=1' --env-var 'member_id=2' --env-var 'completed_status_id=2' --bail --no-report-events --reporters cli
```

Os IDs acima são exemplos; substitua pelos impressos. Cada execução da coleção exige fixtures novos. APP_ENV=local no servidor permite testar a proteção CSRF real, enquanto o seeder exige testing. Credenciais de teste estão limitadas a essa base descartável. Encerre o servidor ao terminar. As migrations e os seeds desse procedimento não usam o banco da aplicação.
