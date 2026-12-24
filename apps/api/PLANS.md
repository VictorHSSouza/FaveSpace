# Plano de evolução da API FaveSpace

Data de referência: 26/10/2026. Status: etapas técnicas e MVP social implementados e validados localmente. A autorização do uso público do AniList permanece pendente.

## Objetivo e contexto

Consolidar uma API Laravel para uma rede social sobre gostos pessoais, começando por animes. O catálogo vem de um provider externo, atualmente AniList; autenticação com Sanctum e permissões com Spatie. Preservar a separação entre dados de catálogo e conteúdo dos usuários.

A análise encontrou contratos de providers, DTOs, services, Form Requests, Resources, policies, factories e testes. O domínio organiza listas por franquia, com entradas por anime/temporada, reviews e histórico de notas. O usuário autorizou a implementação do plano e confirmou comentários, curtidas, compartilhamentos e restrição total do catálogo adulto nesta fase.

A proposta original derivou da revisão do código. A implementação acrescenta testes de regressão e registra as validações abaixo; não representa uma auditoria completa nem validação de infraestrutura de produção.

Todos os caminhos abaixo são relativos a `apps/api`. Arquivos novos são propostas e precisam ser definidos no detalhamento da respectiva etapa.

## Decisões da implementação autorizada

- Cliente inicial: site próprio, seguido de aplicativo e exposição seletiva da API. Autenticação por sessão/CSRF para a SPA e Bearer para clientes sem origem stateful. Tokens duram 30 dias por padrão, com configuração em minutos e múltiplos dispositivos.
- Banco local confirmado como PostgreSQL. O usuário informou que as migrations só rodaram localmente. Nenhum dado local foi apagado e as novas migrations não foram aplicadas ao schema da aplicação nesta entrega; testes PostgreSQL usam schema temporário removido ao final.
- Sessões, fila e cache compartilhado: banco de dados. Logout global e mudanças de senha revogam tokens e sessões de banco. Escritas sociais novas exigem e-mail verificado; não foi acrescentada essa exigência indiscriminadamente às rotas antigas.
- AniList mantido como implementação disponível; uso público ainda sem autorização. Coleta agendada fica desligada por padrão, e chamadas AniList em produção exigem a configuração explícita de aprovação após resolver a pendência externa. Não houve contato com o provider nem troca automática de fonte.
- Busca vazia: `200` com coleção vazia. Personagens usam Resource e envelope paginado uniforme. Rotas de franquia aceitam apenas ID de franquia. Importações HTTP retornam `202`, com status e cancelamento restritos ao solicitante autorizado.
- Paginação por página, 25 itens. Históricos embutidos limitados a 10 registros por relação e históricos completos em endpoints paginados próprios. O feed mantém estado recente de listas; alterações em temporadas atualizam a data da lista.
- Conteúdo adulto identificado por flag/gênero fica restrito inclusive no detalhe, relações, listas, vídeos e interações; franquias com membros adultos ficam ocultas como um todo. Texto dos usuários depende também de denúncia/moderação e renderização segura no frontend.
- MVP social: comentários em reviews de franquia/temporada, uma camada de respostas, marcação de spoiler em comentários, curtidas e compartilhamento idempotente de referência pública. Compartilhar não copia texto nem publica externamente; um feed específico de compartilhamentos não faz parte desta versão.
- Bloqueio nos dois sentidos remove follows e restringe leitura/interação. Denúncias são moderadas por `users.manage`, com resolução/descarte e ocultação. Notificações internas de interações guardam IDs e revalidam visibilidade na entrega/leitura.
- Execuções de importação ficam armazenadas sem expurgo automático nesta versão. Retentativas são limitadas, timeout do job é 60 segundos e o padrão de reserva da fila de banco é 90 segundos. Política de retenção para produção pode ser ajustada posteriormente.

## Forma de execução

- A implementação das etapas foi autorizada no conjunto pelo pedido “Implemente o planejamento”. Alterações fora deste escopo, publicação, contato externo e execução contra dados reais continuam separados da implementação local.
- Cada etapa deve produzir uma alteração revisável e validável. As dependências indicam pré-requisitos; etapas sem dependência podem ser executadas separadamente, sem exigir uma grande refatoração conjunta.
- Antes de implementar, reler o `AGENTS.md`, as regras e skills aplicáveis e conferir versões instaladas. Resolver decisões que mudem contrato, dados ou comportamento de produto antes da implementação dependente.
- Registrar por etapa: status, decisões aprovadas, arquivos efetivamente alterados, validações executadas e pendências. Não marcar testes planejados como executados.
- Usar testes focados no comportamento e nas falhas relevantes, com factories e serviços externos simulados. Confirmar o ambiente de testes isolado antes de rodar testes que alterem dados; o `phpunit.xml` prevê SQLite em memória.
- Rodar os testes pertinentes e o formatador exigido pelo projeto quando houver mudanças PHP. Ampliar a validação quando houver impacto compartilhado ou falhas que justifiquem isso.
- Não executar migrations contra bancos com dados reais nesta fase. Avaliar preservação e recuperação dos dados antes de autorizar mudanças de esquema.
- Ao concluir uma etapa, apresentar evidências e atualizar este plano. Novas funcionalidades sociais devem ser divididas em entregas menores antes de sua execução.

## Prioridades e sequência sugerida

P0: corrigir exposição de dados e esclarecer a viabilidade do provider. P1: proteger contas e estabilizar persistência e importação. P2: melhorar desempenho, contratos e manutenção. P3: ampliar a interação social.

| Etapa | Prioridade | Entrega | Dependências | Status |
| --- | --- | --- | --- | --- |
| 01 | P0 | Privacidade das reviews | Nenhuma | Implementada e validada localmente |
| 02 | P0 | Decisão sobre uso do provider | Autorização antes da publicação | Pendente externa; controles implementados |
| 03 | P1 | Tokens, cadastro e proteção de login | Clientes definidos acima | Implementada e validada localmente |
| 04 | P1 | Recuperação de conta e verificação de e-mail | 03 | Implementada e validada localmente |
| 05 | P1 | Validação e erros de importação | Sem ampliar coleta pública enquanto 02 estiver pendente | Implementada e validada localmente |
| 06 | P1 | Controle compartilhado de chamadas externas | 05; execução pública condicionada à 02 | Implementada e validada localmente |
| 07 | P1 | Persistência consistente e consultas sem escrita | Coordenada com 05 e 06 | Implementada e validada localmente |
| 08 | P1 | Segurança das migrations e atualização de dados | PostgreSQL local confirmado | Implementada e validada localmente |
| 09 | P2 | Paginação e consultas eficientes | 01 | Implementada e validada localmente |
| 10 | P2 | Organização, contratos e documentação | Contratos definidos acima | Implementada e validada localmente |
| 11 | P2 | Regras de conteúdo e URLs | Restrição total aprovada | Implementada e validada localmente |
| 12 | P3 | Conversa, moderação e atividades sociais | MVP definido acima | Implementada e validada localmente |

## 01 — Corrigir privacidade de reviews

**Objetivo:** impedir que outra pessoa obtenha reviews privadas ao consultar uma lista pública, incluindo reviews das temporadas. O detalhe atualmente carrega `reviews` e `seasons.reviews`, e os Resources serializam essas relações sem distinguir o proprietário do visitante.

**Arquivos envolvidos:** `app/Http/Controllers/Api/FranchiseListController.php`; `app/Http/Resources/FranchiseListResource.php`; `app/Http/Resources/AnimeListResource.php`; `app/Policies/FranchiseListPolicy.php`; relações de reviews em `app/Models/FranchiseList.php` e `app/Models/AnimeList.php`; `tests/Feature/AnimeList/FranchiseListCrudTest.php`. Conferir também `app/Http/Resources/FeedItemResource.php` e `tests/Feature/Feed/FeedTest.php`.

**Critérios de aceite:**

- Proprietário autorizado continua vendo suas próprias reviews públicas e privadas.
- Outro usuário autorizado vê somente reviews públicas, tanto da franquia quanto das temporadas, no detalhe e na listagem pública.
- Lista privada permanece inacessível a terceiros; requisições sem autenticação seguem protegidas.
- Alterar IDs de lista, temporada ou review não permite editar ou excluir conteúdo de outra pessoa ou de outro vínculo.
- O feed não revela textos privados, e a correção preserva os demais campos e contratos existentes.

**Testes:** reproduzir a exposição no detalhe com dois usuários e reviews de ambas as visibilidades; verificar IDs e textos ausentes na resposta; cobrir lista privada, proprietário, visitante e ausência de autenticação; testar vínculos aninhados incorretos nas operações de escrita. Executar os testes de listas e feed afetados.

**Decisões adotadas e pendências:** Manter `403` para leitura de lista privada e `404` para vínculos aninhados incorretos. Correção implementada sem liberar leitura anônima; os testes de regressão reproduziram e impediram o vazamento.

## 02 — Validar a estratégia de uso do provider

**Objetivo:** decidir uma fonte e uma estratégia de obtenção de dados compatíveis com o produto antes de ampliar a coleta ou publicar a aplicação. O importador percorre anos desde 1917, e o agendamento reinicia importações semanalmente.

**Arquivos envolvidos para avaliação:** `app/Contracts/AnimeProvider.php`; `app/Contracts/CharacterProvider.php`; `app/Services/AniListClient.php`, `JikanClient.php` e `MyAnimeListClient.php`; `app/Providers/AppServiceProvider.php`; `app/Console/Commands/Import*.php` e `ResetImport*.php`; `routes/console.php`; `config/services.php`; `.env.example`. Registrar a decisão neste plano antes de propor alterações nesses arquivos.

**Critérios de aceite:** documentar a fonte escolhida, finalidade de uso, condições aplicáveis, limites de coleta/armazenamento e necessidade de autorização. Definir atualização incremental, sob demanda ou outra estratégia permitida. Considerar o impacto sobre identificadores e listas existentes se houver troca de fonte.

**Testes/validação:** conferir as condições oficiais atuais e o comportamento dos contratos existentes; testar mapeamento e identidade com respostas simuladas se uma mudança de provider for aprovada. Não iniciar coleta real como forma de validação.

**Decisões adotadas e pendências:** O usuário confirmou produto público sem autorização. A autorização/compatibilidade do AniList continua pendente externa. Controles técnicos impedem chamadas em produção sem confirmação operacional e desativam coleta agendada por padrão; isso não substitui autorização do provider.

Referências consultadas na análise, a reconfirmar nesta etapa: [termos do AniList](https://docs.anilist.co/guide/terms-of-use) e [limites de requisição](https://docs.anilist.co/guide/rate-limiting). O enquadramento do projeto ainda precisa ser esclarecido; este plano não representa autorização do provider.

## 03 — Fortalecer tokens, cadastro e login

**Objetivo:** definir o ciclo de acesso da conta e evitar cadastro parcial. Hoje o Sanctum tem expiração global `null`, o login emite novos tokens e o cadastro cria usuário antes de atribuir a role, sem transação explícita.

**Arquivos envolvidos:** `app/Http/Controllers/Api/AuthController.php`; `app/Models/User.php`; `config/sanctum.php`; `app/Providers/AppServiceProvider.php`; `bootstrap/app.php`; `routes/api.php`; `tests/Feature/AuthTest.php`; `tests/Feature/Auth/AuthThrottleTest.php`. Form Requests de autenticação e endpoints de gestão de acessos, se aprovados, serão novos.

**Critérios de aceite:** cadastro, role e token ficam consistentes diante de falhas; tokens possuem política explícita de validade; logout revoga o acesso correto; usuário pode revogar todos os acessos por um fluxo definido; proteção de login considera IP e conta sem permitir bloqueio indiscriminado de usuários; erros não revelam credenciais.

**Testes:** token válido, expirado e revogado; logout e revogação global; falha na atribuição de role sem usuário parcialmente criado; credenciais inválidas; limites por IP e conta; preservação de permissões e proteção das rotas.

**Decisões adotadas e pendências:** SPA própria com sessão/CSRF e suporte Bearer aos futuros clientes. Tokens com validade configurável de 30 dias, múltiplos dispositivos e expiração global também aplicada aos antigos. Cadastro transacional, logout atual/global e limitação por IP mais conta/IP implementados.

## 04 — Completar recuperação de conta e verificação de e-mail

**Objetivo:** permitir recuperar e alterar senha e comprovar controle do e-mail.

**Arquivos envolvidos:** `app/Models/User.php`; `app/Http/Controllers/Api/AuthController.php`; `routes/api.php`; `config/auth.php`; `config/mail.php`; `.env.example`; tabela `password_reset_tokens` prevista na migration inicial de usuários. Novos Requests, notificações, controllers e testes de autenticação serão definidos conforme os fluxos aprovados.

**Critérios de aceite:** recuperação com token temporário e de uso único; alteração autenticada com validação apropriada; verificação e reenvio de e-mail protegidos; respostas de recuperação não enumeram contas; revogação de acessos segue política definida.

**Testes:** token inválido, vencido e reutilizado; senha incorreta no fluxo autenticado; URLs de verificação inválidas/expiradas; reenvio limitado; notificações simuladas; rotas que exigirem e-mail verificado.

**Decisões adotadas e pendências:** Notificações de e-mail em fila; recuperação usa FRONTEND_URL/reset-password. Troca/recuperação revogam todos os acessos. Novas escritas sociais exigem e-mail verificado. Serviço real de e-mail e frontend são configuração/entrega posteriores.

## 05 — Validar entradas e padronizar falhas de importação

**Objetivo:** rejeitar parâmetros inválidos e traduzir indisponibilidade do provider em respostas previsíveis. Os controllers capturam falhas de conexão, enquanto o client AniList também lança `RuntimeException` para falhas HTTP/GraphQL.

**Arquivos envolvidos:** `app/Http/Controllers/Api/AnimeController.php` e `CharacterController.php`; `app/Services/AniListClient.php`; `app/Services/AnimeService.php` e `CharacterService.php`; comandos de importação; `config/services.php`; novos Form Requests e exceções, se necessários. Testes: `tests/Feature/Anime/ImportAnimesTest.php`, `AniListClientTest.php` e `tests/Feature/Character/AniListCharacterImportTest.php`.

**Critérios de aceite:** `page`, `limit` e identificadores têm limites explícitos; valor inválido gera `422` sem chamada externa; definir a precedência entre limite enviado e limite configurado; diferenciar fim de catálogo, entidade ausente e falha externa; falhas conhecidas não escapam como `500` genérico; preservar permissões e throttle das importações.

**Testes:** entradas ausentes, negativas, inválidas e acima do limite; timeout, HTTP `429`, `5xx`, erros GraphQL com HTTP `200`, payload inesperado e catálogo vazio; usuário sem permissão; progresso preservado quando houver falha.

**Decisões adotadas e pendências:** `page` positivo limitado a 100000; `limit` entre 1 e 25, com valor explícito prevalecendo sobre o padrão. Identificadores positivos e alias `mal_id` exclusivo. HTTP enfileira e acompanha status; falhas externas mantêm mensagem pública genérica. Retornos internos sentinela foram preservados para evitar refatoração desnecessária.

## 06 — Coordenar requisições e executar importações em fila

**Objetivo:** compartilhar o orçamento de chamadas entre animes, personagens, relações e entradas HTTP, respeitando limites do provider e permitindo acompanhamento da execução.

**Arquivos envolvidos:** clients e services de importação; `app/Console/Commands/Import*.php`; `routes/console.php`; controllers de importação; `config/queue.php`; `config/cache.php`; models `AnimeImport`, `CharacterImport` e `AnimeRelationImport`. Jobs, armazenamento de acompanhamento e endpoint de status são propostas a detalhar; migrations somente se necessárias.

**Critérios de aceite:** controle compartilhado funciona entre processos; respeitar `Retry-After` e headers pertinentes; retentativas limitadas, com espera progressiva; execução repetida não duplica dados; retomada preserva progresso; importação HTTP retorna `202` com identificador e consulta de status protegida; falhas definitivas ficam observáveis sem dados sensíveis.

**Testes:** HTTP e filas simulados; contenção pelo mesmo orçamento; retentativas e esgotamento; retomada e execução repetida; status acessível somente ao usuário/perfil autorizado. Validar concorrência com infraestrutura equivalente à escolhida, além dos testes unitários.

**Decisões adotadas e pendências:** Cache compartilhado e fila de banco. Orçamento AniList padrão de 30/min, cooldown compartilhado e Retry-After. Jobs com timeout de 60s, até 20 tentativas, exclusão mútua e estado persistido por página. Execuções mantidas sem expurgo automático; cancelamento não desfaz páginas gravadas. Carga real de múltiplos workers em produção não foi exercitada.

## 07 — Garantir consistência de catálogo e remover escrita em GET

**Objetivo:** impedir importações parcialmente persistidas e retirar a criação de temporadas do detalhe de listas. Atualmente `show()` chama sincronização que pode criar entradas para todas as listas da franquia.

**Arquivos envolvidos:** `app/Services/AnimeService.php`; `CharacterService.php`; `FranchiseService.php`; `FranchiseListService.php`; `app/Http/Controllers/Api/FranchiseListController.php`; fluxo de reconstrução/importação; testes de importação e `tests/Feature/AnimeList/FranchiseListCrudTest.php`.

**Critérios de aceite:** definir transação por entidade e suas relações, sem manter chamadas de rede dentro de transações longas; consultas GET não criam nem atualizam registros de domínio; sincronização ocorre em fluxo explícito de atualização; repetição e concorrência não geram temporadas duplicadas; notas, reviews e IDs referenciados por usuários são preservados.

**Testes:** falha entre gravação da entidade e relações com rollback; repetição da importação; GET com temporadas faltantes sem alteração de dados; sincronização após novo anime; concorrência e preservação de vínculos no rebuild.

**Decisões adotadas e pendências:** Transação por entidade e relações, sem chamada de rede dentro da transação. GET não sincroniza temporadas; sincronização permanece em criação/atualização/rebuild explícitos e usa criação idempotente. Preservada a regra existente de listas concluídas; atualização de temporada também toca a lista para o feed.

## 08 — Revisar migrations e preservação de dados

**Objetivo:** validar instalação limpa e atualização de bases existentes. A reorganização das listas descarta entradas sem franquia e não possui reversão completa no `down()`.

**Arquivos envolvidos:** `database/migrations/2026_10_18_233936_create_franchises_and_repoint_franchise_ids.php`; `2026_10_18_234004_create_franchise_lists_and_rework_anime_lists.php`; `2026_10_19_003010_remove_user_and_visibility_from_anime_lists.php`; `2026_10_19_003431_change_list_scores_to_decimal.php`; migrations anteriores relacionadas; `database/seeders`; testes específicos de migração a definir.

**Critérios de aceite:** instalação limpa com seeders funciona; atualização preserva usuários, listas, notas e reviews ou identifica explicitamente exceções aprovadas; não há descarte silencioso de registros sem franquia; chaves estrangeiras e unicidade permanecem válidas; recuperação/rollback tem procedimento verificável e limitações documentadas.

**Testes:** banco descartável vazio e base representativa do esquema anterior, incluindo entradas sem franquia, reviews privadas e notas decimais; validar no mecanismo de produção escolhido, além de SQLite quando pertinente; testar rollback suportado ou restauração prevista.

**Decisões adotadas e pendências:** PostgreSQL local confirmado e histórico não distribuído, permitindo correção da migration antiga. Entradas sem franquia recebem uma franquia; visibilidade de listas agrupadas é combinada conservadoramente. Rollback destrutivo da transformação é recusado. Validada instalação PostgreSQL em schema temporário e upgrade com dados em SQLite; dados já perdidos antes desta entrega só são recuperáveis de backup.

## 09 — Paginar coleções e reduzir consultas e payloads

**Objetivo:** manter custo previsível conforme crescem seguidores, listas, temporadas e históricos.

**Arquivos envolvidos:** `app/Http/Controllers/Api/FollowController.php`, `FranchiseListController.php`, `FranchiseController.php` e `FeedController.php`; `app/Services/FranchiseService.php`; Resources e relações de listas; testes de follow, feed, franquias e listas. Novos índices somente após análise das consultas no banco escolhido.

**Critérios de aceite:** seguidores, seguindo e listas paginados com limites e ordenação estáveis; resumo de franquia não carrega todas as relações de temporadas por item; feed obtém a review pública necessária sem carregar todo o histórico; históricos extensos têm acesso limitado ou separado; privacidade preservada; medir consultas e volume de resposta antes/depois.

**Testes:** múltiplas páginas, página vazia e ordenação determinística; registros com muitos relacionamentos; ausência de vazamento privado; consultas com volume crescente para detectar N+1; compatibilidade dos campos e metadados documentados.

**Decisões adotadas e pendências:** Paginação por página, 25 itens; históricos embutidos de até 10 e endpoints de histórico completo. Resumos de franquias usam relações carregadas em lote, e o feed usa última review pública e média de notas agregada. Teste compara quantidade de consultas com uma e cinco franquias.

## 10 — Consolidar organização e contrato da API

**Objetivo:** reduzir código obsoleto e ambiguidades e tornar a API reproduzível para consumidores e desenvolvimento.

**Arquivos envolvidos:** `app/Http/Controllers/Api/AnimeListController.php` e `GenreController.php`; Requests antigos de listas; `CharacterController.php` e controllers de busca; Resources; `app/Services/FranchiseService.php`; `routes/api.php`; `README.md`; `.env.example`; `config/services.php`; testes dos endpoints afetados. Local/formato do OpenAPI a definir.

**Critérios de aceite:** confirmar referências antes de remover código sem rotas; não publicar o CRUD de gêneros sem autorização adequada; padronizar envelopes e erros sem expor dados internos; definir buscas sem resultado; uma rota de franquia identifica inequivocamente uma franquia, sem aceitar alternativamente ID de anime; documentar setup, provider, seeders, filas, scheduler e autenticação; contrato OpenAPI cobre endpoints mantidos.

**Testes:** regressão das rotas afetadas; busca vazia; colisão entre IDs de anime e franquia; serialização sem campos sensíveis; verificação do contrato OpenAPI e reprodução do setup em ambiente descartável quando essa documentação for alterada.

**Decisões adotadas e pendências:** Removidos controllers/Requests antigos sem referências de rotas; gêneros não ganharam CRUD público. Busca vazia retorna 200, personagens usam Resource e IDs de franquia são inequívocos. README e openapi.json adicionam setup, mudanças de contrato, autenticação e endpoints; teste confere cobertura de métodos/rotas.

## 11 — Definir conteúdo adulto, spoilers e URLs externas

**Objetivo:** estabelecer regras consistentes de conteúdo e links antes de ampliar publicação pelos usuários. A listagem `/anime/all` não aplica o filtro da listagem principal; URLs de vídeos aceitam uma URL válida sem validar correspondência com a fonte declarada.

**Arquivos envolvidos:** `app/Http/Controllers/Api/AnimeController.php`; `FranchiseController.php`; `AnimeVideoController.php`; `app/Models/Anime.php` e `Franchise.php`; Requests de vídeos e perfil; Resources; `tests/Feature/Anime/AnimeSeriesAndHentaiFilterTest.php`; `tests/Feature/AnimeVideo/AnimeVideoCrudTest.php` e testes de perfil. Campos de spoilers/preferências exigem modelagem posterior.

**Critérios de aceite:** aplicar a política aprovada em listagem, busca, detalhe e relações; definir quais protocolos/domínios são aceitos e validar coerência entre fonte e URL; documentar o tratamento seguro de texto pelo cliente; se houver busca de mídia no servidor, definir proteção contra SSRF antes de implementá-la. A aceitação de URL atual não comprova SSRF, pois isso depende de uma requisição feita pelo servidor.

**Testes:** acesso direto e por relações a conteúdo restrito conforme política escolhida; filtros consistentes; URLs com protocolo/domínio não permitido e fonte divergente; texto com marcação não causa interpretação inesperada no contrato definido.

**Decisões adotadas e pendências:** Usuário aprovou restrição total do catálogo adulto nesta fase. URLs aceitam HTTP/HTTPS; YouTube/TikTok validam host e mudança isolada de fonte também revalida a URL. Spoiler é campo de comentário no MVP. Não há busca de mídia no servidor nesta entrega.

## 12 — Entregar interação social e moderação

**Objetivo:** permitir conversas sobre animes com controles mínimos de convivência. Tratar como evolução do produto, não como correção já aprovada.

**Arquivos envolvidos:** `routes/api.php`; models de usuários e reviews; `app/Http/Controllers/Api/FeedController.php`; `app/Http/Resources/FeedItemResource.php`; policies e testes sociais existentes. Novos models, migrations, controllers, Requests, Resources e testes de comentários, bloqueios, denúncias, atividades e notificações serão definidos em planos menores.

**Critérios de aceite:** aprovar e implementar separadamente comentários/respostas com autorização do autor; bloqueio e denúncia com fluxo de moderação antes de abertura pública; impedir interação e acesso a conteúdo privado por comentários ou notificações; definir se o feed mostra estado atual ou histórico de eventos; se houver eventos, edições e atualizações de temporadas devem ter comportamento explícito; notificações não expõem texto privado nem são enviadas antes de confirmação da transação.

**Testes:** comentário/resposta e edição/exclusão por autor; tentativa de acesso ou alteração por terceiros; spam e limites; efeitos do bloqueio em interação e leitura; denúncia e autorização de moderadores; eventos repetidos; atualização de temporadas; notificações simuladas respeitando visibilidade e destinatários.

**Decisões adotadas e pendências:** MVP autorizado com comentários/respostas em reviews, curtidas e compartilhamentos internos. Bloqueio bidirecional, denúncia e moderação por users.manage, notificações internas sem cópia de texto. Feed continua de estado recente, não de eventos imutáveis; feed próprio de compartilhamentos, notificações de follow, restauração de conteúdo oculto e posts independentes ficam para evolução posterior.

## Registro de execução

| Data | Etapa | Alteração/decisão | Validação observada | Pendências |
| --- | --- | --- | --- | --- |
| 26/10/2026 | Planejamento | Criação deste documento solicitada pelo usuário; implementação não iniciada | Conferência dos caminhos e dos trechos centrais do código; nenhuma suíte executada nesta tarefa | Revisar prioridades e autorizar uma etapa |
| 26/10/2026 | Autorização | Usuário pediu implementação do plano e confirmou site, aplicativo futuro, API seletiva, PostgreSQL local, restrição de adultos e interações em reviews | Decisões incorporadas acima; sem reset de dados | AniList público ainda sem autorização |
| 26/10/2026 | 01 e 07 | Corrigido carregamento de reviews privadas; GET deixou de criar temporadas; transações por entidade e relações; sincronização idempotente em operações explícitas | Testes de privacidade inicialmente reproduziram os dois defeitos; regressões de listas/feed e rollback de anime/personagem passaram | Nenhuma pendência de código identificada neste escopo |
| 26/10/2026 | 03 e 04 | Sessão/CSRF, Bearer com validade, revogação de acessos, cadastro transacional, recuperação/troca de senha e verificação de e-mail | Testes de autenticação, CSRF real no middleware, tokens vencidos/revogados, links assinados e recuperação passaram | Configurar frontend, e-mail e workers ao executar/deployar |
| 26/10/2026 | 02, 05 e 06 | ImportRun, job paginado, cancelamento, validação de parâmetros, limite/cooldown compartilhados e bloqueio de chamadas AniList em produção sem confirmação | Testes de entradas inválidas, permissões, erros HTTP/GraphQL, 429/Retry-After, isolamento entre usuários, retomada e reexecução passaram | Autorização externa do AniList; carga de produção com múltiplos workers não exercitada |
| 26/10/2026 | 08 | Preservação de listas sem franquia e rollback da transformação recusado; migrations novas de importações, interações e notificações | `FAVESPACE_TEST_POSTGRES=1` habilitou instalação/seeds e consultas reais em schema PostgreSQL temporário; upgrade com dados representativos validado em SQLite | Aplicar migrations novas no banco da aplicação em momento próprio; dados locais preservados |
| 26/10/2026 | 09 e 10 | Paginação, histórico separado, consultas em lote/agregadas, Resources, remoção de código antigo e documentação de contratos | Testes de paginação, limite de históricos, quantidade de consultas e cobertura de métodos/rotas no OpenAPI passaram | Sem mudança de dependências |
| 26/10/2026 | 11 e 12 | Restrição de catálogo adulto, validação de URLs, comentários/respostas, likes/shares, bloqueios, denúncias/moderação e notificações internas | Regressões de acesso direto/indireto, vínculos, proprietário, fonte de URL, idempotência, spam, bloqueio e visibilidade de notificações passaram | Frontend e feed próprio de compartilhamentos são evoluções posteriores |
| 26/10/2026 | Validação completa | `PAO_DISABLE=1 FAVESPACE_TEST_POSTGRES=1 php vendor/bin/phpunit --no-coverage --display-warnings` (variáveis definidas pelo PowerShell) | **129 testes, 913 asserções, zero avisos, código de saída 0**; schema PostgreSQL temporário removido | Nenhuma publicação realizada |
| 26/10/2026 | Higiene da suíte | Removidos dois arquivos ExampleTest com todos os métodos comentados; mantido diretório Unit com `.gitkeep` | A suíte antes emitia dois avisos e saía com código 1 apesar das asserções passarem; nenhum teste executável foi removido | Nenhuma |

### Arquivos efetivos por entrega

- 01: `FranchiseListController` e `tests/Feature/FranchiseListPrivacyTest.php`; preservadas as policies existentes.
- 02/05/06: `ImportRunController`, `ImportAnimeRequest`, `ImportCharacterRequest`, `ImportRun`, `ImportCatalog`, `ProviderRequestLimiter`, `AnimeProviderException`, `AniListClient`, `config/services.php`, `routes/api.php`, `routes/console.php`, migration `2026_10_26_175312_create_import_runs_table.php` e testes de importação/limites/fila.
- 03/04: `AuthController`, `AccountSecurityController`, `User`, `AppServiceProvider`, notificações `VerifyAccountEmail`/`ResetAccountPassword`, `bootstrap/app.php`, `config/sanctum.php`, `config/cors.php`, rotas e testes de conta/contrato.
- 07/08: `AnimeService`, `CharacterService`, `FranchiseService`, `FranchiseListService`, migration histórica de reorganização e `tests/Feature/MigrationSafetyTest.php`.
- 09/10: controllers de follow/feed/listas/franquias/personagens/vídeos, models/Resources correspondentes, `README.md`, `.env.example`, `openapi.json`, testes de paginação/contrato e remoção dos controllers/Requests antigos sem referências.
- 11: middleware `RestrictAdultContent`, scopes de catálogo, `VideoSourceUrl`, Requests de vídeos/perfil, Resources de anime e testes de conteúdo/URLs.
- 12: `ReviewInteractionController`, `UserBlockController`, `ModerationController`, `NotificationController`, `ReviewAccessService`, models `UserBlock`/`ReviewComment`/`ReviewInteraction`/`ContentReport`, trait `HasReviewInteractions`, `ReviewCommentResource`, notificação `ReviewActivity`, migrations `2026_10_26_175701_create_social_interactions_tables.php` e `2026_10_26_175717_create_notifications_table.php`, rotas e `tests/Feature/SocialInteractionTest.php`.
- Suporte à validação: `phpunit.xml` força SQLite em memória e `tests/TestCase.php` impede HTTP externo acidental; o teste PostgreSQL é opt-in e usa somente schema isolado em host local.

### Pendências para execução e publicação

- Aplicar as migrations novas no schema da aplicação e revisar as variáveis de `.env.example`, sem sobrescrever o `.env` existente nem gerar nova chave em instalação já utilizada.
- Configurar o domínio real da SPA, e-mail e workers/scheduler conforme `README.md`; não houve deploy nem alteração de infraestrutura nesta entrega.
- Esclarecer autorização/compatibilidade do uso público do AniList ou aprovar outra fonte antes da publicação. A etapa 02 não está concluída.
- Avaliar carga real, retenção e observabilidade ao preparar a infraestrutura de produção. Notificações de follow, feed de compartilhamentos, posts independentes e restauração de conteúdo moderado não fazem parte do MVP implementado.

Ao registrar uma conclusão futura, incluir comandos executados e resultados reais. Etapa com falhas de validação ou critérios de aceite pendentes permanece em andamento ou com impedimento descrito.

## Evolução aprovada em 27/10/2026 — Integridade e favoritos

Escopo autorizado pelo usuário: FKs explícitas em comentários, interações e denúncias; favoritos públicos de anime/franquia/lista pública; textos salvos privadamente; pastas privadas apenas para listas favoritadas. A marcação antiga `franchise_lists.favorite` permanece independente. Nenhuma migration foi aplicada ao banco da aplicação.

### Prioridade 1 — Integridade e conversão

**Objetivo:** garantir referências, unicidade, tipos e exclusões pelo banco sem perder dados antigos.

**Arquivos envolvidos:** migrations novas `2026_10_27_002808_replace_social_morphs_with_explicit_foreign_keys.php` e `2026_10_27_002809_create_catalog_favorites_and_folders_tables.php`; `ReviewInteractionKind`; models e trait `HasReviewInteractions`; `ReviewInteractionController`, `ModerationController` e `AppServiceProvider`.

**Implementado:** FKs específicas, CHECK de exatamente um alvo para comentários/interações/favoritos, até um alvo em denúncias, enum e CHECK de kind, comentário aceita somente favorite. Resolvedores de domínio substituem morphTo. Cascatas removem dependentes; denúncias mantêm identificação histórica com SET NULL. Conversão transacional reconhece aliases/FQCNs e recusa dados inválidos antes da troca de tabelas. SQLite usa reconstrução; PostgreSQL ajusta sequências e bloqueia tabelas sociais. Migrations anteriores foram mantidas neste ajuste.

**Critérios de aceite e testes:** `ExplicitSocialRelationsTest` verifica CHECKs, FKs, duplicações, cascatas por SQL e contrato de moderação após exclusão. `SocialReferenceMigrationTest` preserva dados e vínculos, testa aliases, IDs/sequências, recusa inconsistências e rollback destrutivo, usando bancos isolados.

**Decisões pendentes:** aplicação operacional posterior, com backup e suspensão de escritores. Rollback da conversão exige correção por nova migration ou backup; favoritos/pastas não admitem rollback com dados.

### Prioridade 2 — Favoritos públicos e textos privados

**Objetivo:** permitir marcações idempotentes com regras de exposição próprias.

**Arquivos envolvidos:** `FavoriteController`; `CatalogFavorite`; trait `HasCatalogFavorites`; `SavedTextResource` e `CatalogFavoriteResource`; Resources/controllers de catálogo, listas e reviews; `ListFavorited` e `NotificationController`; `routes/api.php`.

**Implementado:** ações de favorito nos três alvos de catálogo, salvamento de reviews/comentários, coleções próprias com filtros, exclusão própria por ID mesmo com alvo inacessível. Catálogo expõe contador e estado do visitante; textos não expõem contador nem notificam. Somente lista pública pode receber favorito público, inclusive quando o visitante é proprietário. Notificação de lista ocorre apenas na criação e revalida visibilidade.

**Critérios de aceite e testes:** `FavoriteApiTest` cobre alvos, idempotência, estado individual, privacidade, bloqueios bidirecionais, moderação, adulto, propriedade, notificações, paginação estável e consultas limitadas. Consultas filtram visibilidade antes dos resultados e totais.

**Decisões pendentes:** nenhuma de produto neste escopo; a liberação pública continua dependendo da autorização do provider registrada anteriormente.

### Prioridade 3 — Pastas privadas

**Objetivo:** organizar somente listas favoritadas, com uma pasta opcional por favorito.

**Arquivos envolvidos:** `FavoriteFolder`, `FavoriteFolderController`, `FavoriteFolderRequest`, relações em `User`/`CatalogFavorite`, factories, migration de favoritos e rotas.

**Implementado:** CRUD privado; nomes aparados, obrigatórios, até 100 caracteres e únicos com grafia exata por dono. PATCH move/retira de pasta própria. Exclusão de pasta mantém favoritos sem pasta. GET de catálogo aceita type e folder_id, usando 0 para listas sem pasta. Coleções de 25 itens ordenadas por criação e ID decrescentes; contagem da pasta inclui somente listas visíveis.

**Critérios de aceite e testes:** `FavoriteApiTest` cobre acesso por terceiros, associação exclusiva de listas, troca/null, nomes, filtros e exclusão sem perda. Restrições de referência/alvo e SET NULL também são exercitadas nos dois bancos.

**Decisões pendentes:** nenhuma; pastas não organizam animes, franquias ou textos.

### Prioridade 4 — Contrato e verificação

**Objetivo:** entregar contrato revisável e preservar os recursos sociais anteriores.

**Arquivos envolvidos:** `openapi.json`, `README.md`, `PLANS.md`, testes novos e regressões existentes.

**Implementado:** documentação de endpoints, filtros, respostas públicas/privadas, auditoria histórica, compatibilidade da marcação pessoal antiga e procedimento de atualização sem reset. OpenAPI inclui autenticação e todos os novos métodos/rotas.

**Critérios de aceite e testes:** executar suíte completa, Pint, teste de cobertura do contrato, testes de conversão e restrições em SQLite e PostgreSQL temporário. Registrar os resultados finais abaixo.

**Decisões pendentes:** execução no banco da aplicação permanece separada desta implementação; nenhuma publicação ou reset autorizado/realizado.

### Registro desta evolução

| Data | Entrega | Validação observada | Pendência |
| --- | --- | --- | --- |
| 27/10/2026 | Conversão com dados representativos | SQLite e PostgreSQL em schema temporário preservaram IDs, timestamps, respostas e denúncias órfãs; CHECKs/FKs e cascatas verificadas nos dois bancos | Aplicação operacional posterior |
| 27/10/2026 | Favoritos, textos e pastas | Testes dos novos endpoints passaram, incluindo privacidade, propriedade e revalidação de conteúdo salvo | Nenhuma de implementação neste escopo |
| 27/10/2026 | Verificação completa | `PAO_DISABLE=1 FAVESPACE_TEST_POSTGRES=1 php vendor/bin/phpunit --no-coverage --display-warnings` (variáveis no PowerShell): **172 testes, 1.291 asserções, nenhum aviso, saída 0**. `php vendor/bin/pint --dirty --format agent`: passou. Cobertura de rotas OpenAPI e teste de consultas limitadas incluídos na suíte | Migrations do banco da aplicação não executadas; schemas temporários removidos pelos testes |

## Correções prioritárias — 10/11/2026

Plano aprovado com três branches permanentes e entregas independentes de preservação de favoritos, paginação de importação, visibilidade de notificações e suspensão/auditoria. Backend e frontend criadas no commit 503f730 e publicadas com upstream. CI adicionado para SQLite, PostgreSQL isolado e Pint. Resultados das entregas serão registrados abaixo.

Proteção remota da main bloqueada pela resposta 403 do GitHub, exigindo GitHub Pro para repositório privado. Integrações serão feitas por PR com verificação manual dos checks enquanto essa restrição externa persistir.

### Entrega 1 — Preservação no rebuild

Implementada transferência transacional, deduplicação determinística, preservação em divisões e proteção de limpeza. Regressões específicas passaram e a suíte completa local passou com PostgreSQL isolado, 176 testes e 1.305 asserções. Pint aprovado. O CI inicial revelou dependência do provider do .env em um teste existente, corrigida por configuração explícita no phpunit.xml.

### Entrega 2 — Jobs por página

Implementado ImportCatalogPage com cursor esperado, atualização transacional e próximo job na mesma conexão. ImportCatalog mantém compatibilidade com mensagens antigas. Testes pertinentes passaram com 25 páginas processadas pelo worker, mensagem antiga com 25 tentativas, reentrega, falha atrasada e rollback do avanço ao falhar o enfileiramento.

### Entrega 3 — Visibilidade e notificações

Implementadas referências indexáveis, canal de banco estendido e conversão de notificações existentes. Listagem e marcação de leitura usam os mesmos filtros SQL. Contadores de comentários agora usam a visibilidade do visitante. Regressões verificam raiz oculta, bloqueio, paginação, totais, número de consultas e preservação de JSON após exclusão de alvo. A migration nova será aplicada ao banco da aplicação em etapa operacional própria.

### Entrega 4 — Abuso, suspensão e auditoria

Implementados limites configuráveis e verificação de e-mail nas escritas de produto. Suspensão revoga acessos e oculta o conteúdo/contribuições até reativação. Auditoria administrativa é transacional, idempotente e protegida por triggers em SQLite e PostgreSQL, preservando IDs históricos após exclusões. Novos endpoints e requisito reason na moderação documentados no OpenAPI. O teste PostgreSQL também verifica a concorrência entre rebuild e criação de favorito e o rollback conjunto de cursor e job. Aplicação das migrations ao banco da aplicação continua pendente.

### Validação final das quatro entregas

Em 10/11/2026, a suíte completa passou com FAVESPACE_TEST_POSTGRES=1 e PAO_DISABLE=1, 202 testes, 1.552 asserções e nenhum aviso. Pint aprovado. PostgreSQL temporário validou locks concorrentes, referências de notificações, proteção de auditoria e rollback atômico de cursor/job. SQLite validou as regressões completas, incluindo 25 páginas pelo worker, falha terminal, cancelamento durante provider e entregas intercaladas. Os PRs iniciais de CI, rebuild, importação e notificações foram integrados após os checks. Proteção remota da main segue bloqueada pelo plano GitHub do repositório privado.

## Preparação do backend — execução de 12/11/2026

Escopo autorizado: quatro audiências, amigos próximos direcionais com consentimento, privacidade nas consultas sociais, versões de review atualizadas pelo PATCH da lista, Mailpit e contrato de integração. As migrations anteriores foram aplicadas pelo usuário; as novas não foram aplicadas ao banco da aplicação.

### Etapas 1 a 3 — Audiências e relacionamentos

**Objetivo:** centralizar a audiência e aplicá-la antes de consultar/paginar, preservando o cartão básico do perfil e a audiência da review para comentários.

**Arquivos envolvidos:** Visibility, AudienceAccess, modelos/scopes/policies/Resources de usuários/listas/reviews/vídeos/favoritos/notificações, CloseFriendController, CloseFriendInvited e migration nova de audiências/associações.

**Implementado:** public/friends/close_friends/private; compatibilidade dos aliases antigos com rejeição de conflito; teto do perfil e da lista; convites direcionais, aceite exclusivo do destinatário, remoção por participante, notificação pendente e limpeza de vínculos ao bloquear. Referências salvas são reavaliadas sem perder a exclusão própria por ID. Amigos próximos não criam follows. Suspensão preserva vínculos e impede exposição.

**Aceite e testes:** AudiencePrivacyTest/CloseFriendTest verificam matriz de audiências, convites, independência dos follows, cartão básico, comentário de perfil restrito, perda de acesso, notificações, suspensão e quantidade constante de consultas. Testes sociais anteriores continuam cobrindo bloqueio, adulto e moderação.

**Decisões pendentes:** nenhuma de produto. Aplicação operacional das migrations permanece separada.

### Etapa 4 — Formulário transacional e versões

**Objetivo:** gravar nota/status/review juntos no PATCH da lista, sem endpoint independente de escrita de texto.

**Arquivos envolvidos:** ReviewVersionService, FranchiseListService/controller/requests, ReviewPublication, traits dos modelos, migration nova de publicações e Resources/OpenAPI.

**Implementado:** publicação estável com versão atual, IDs antigos preservados, sequência por publicação, interações por versão, expected_review_id com 409, histórico com audiência própria e atual sem fallback. Visibilidade isolada usa os PATCHes já existentes das versões. Completed exige texto em criação/seleção explícita; legado sem texto retorna needs_review. Exclusão não promove versão antiga.

**Aceite e testes:** ReviewVersionTest verifica atomicidade, rollback, conflitos, herança de audiência, conclusão, histórico direto e preservação das interações. BackendMigrationTest converte dados representativos em SQLite/PostgreSQL, preserva IDs/timestamps/comentários/interações/denúncias, rejeita relações inválidas, verifica cascatas e rollback recusado. PostgreSQL verifica bloqueio concorrente da lista.

**Decisões pendentes:** nenhuma de produto. Novas migrations exigem backup e coordenação de escritores/workers antes de aplicação operacional.

### Etapa 5 — E-mails e integração

**Objetivo:** comprovar autenticação e contratos que o frontend utilizará.

**Arquivos envolvidos:** compose.mailpit.yml, .env.example, FrontendIntegrationSeeder, coleção Postman, MailpitDeliveryTest, SanctumCookieContractTest, workflow API, README e OpenAPI.

**Implementado:** SMTP Mailpit somente em loopback, ambiente local ajustado, processamento real da fila no teste SMTP, destinatários exclusivos, recuperação/verificação pelos links entregues. Fixtures recusam ambiente e base inadequados. Coleção cobre cookies/CSRF e Bearer, formulário, audiências, convites e revogação de acesso. CI inclui SMTP no job SQLite e conversão nova no PostgreSQL.

**Validação observada:** suíte completa com FAVESPACE_TEST_POSTGRES=1, FAVESPACE_TEST_MAILPIT=1 e PAO_DISABLE=1: 228 testes, 1.806 asserções, nenhum aviso e saída 0. Pint aprovado. A coleção Postman executou 25 requisições e 28 verificações sem falha em servidor HTTP e SQLite descartáveis, sem publicar relatórios no Postman cloud. Os testes PostgreSQL usaram schemas temporários e os removeram ao concluir. O servidor descartável foi encerrado; Mailpit local permanece disponível.

**Decisões pendentes:** provedor de envio pela internet e fonte de catálogo autorizada serão definidos antes da publicação pública. O protótipo de frontend não foi incorporado. As duas migrations novas permanecem como aplicação operacional separada; o banco e a fila da aplicação não foram resetados.


## Perfis binários e cinco audiências — execução de 16/11/2026

Escopo autorizado: perfil public/private; conteúdo public/followers/friends/close_friends/private; follows sujeitos a aprovação em perfil privado; amigos próximos adicionados diretamente entre seguidores efetivos. Friends exige reciprocidade e amigos próximos não a substituem. Public somente em perfil público; followers somente em privado. As mudanças do perfil convertem public ↔ followers em ambos os sentidos, incluindo todas as versões e configurações dos históricos. Abrir o perfil aceita pedidos pendentes; fechar mantém seguidores atuais.

### Etapa 1 — Perfil e audiência separados

**Objetivo:** validar e consultar as audiências respeitando o perfil e os demais filtros de segurança.

**Arquivos envolvidos:** ProfileVisibility, Visibility, AudienceAccess, ContentVisibility, User/scopes/Resource, requests de perfil, serviços de listas/reviews e controllers de vídeos/reviews.

**Implementado:** enums separados, cartão básico com visibility e estado do pedido, consultas antes da paginação, validação transacional de audiências explícitas/herdadas/aliases. Perfil privado exige follow efetivo; conteúdo friends exige reciprocidade. Comentários continuam seguindo a review. Compartilhamentos/favoritos followers revalidam o acesso original; remoções próprias por ID permanecem disponíveis.

**Aceite e testes:** FollowerPrivacyTest e AudiencePrivacyTest cobrem a matriz, combinações inválidas, comentários de perfis restritos, notificações, referências salvas, suspensão, paginação e quantidade constante de consultas.

### Etapa 2 — Solicitações e gestão de seguidores

**Objetivo:** aprovar/recusar/cancelar pedidos e remover seguidores com autorização correta.

**Arquivos envolvidos:** FollowRequest/model/factory, FollowService, FollowRequestController, FollowController, FollowRequested/FollowAccepted, SocialNotification, NotificationVisibility e rotas.

**Implementado:** follow público imediato (200), privado pendente (202), resposta data.status/follow_request_id, coleções próprias de 25 itens, aceite/recusa apenas pelo destinatário e remoção pelo proprietário. Pedidos encerrados retornam 404; repetições não duplicam vínculos/notificações. Notificações usam FKs SET NULL, entrega após commit e filtros de acesso antes de contar/paginar.

**Aceite e testes:** solicitação, duplicação, autoria, aprovação, recusa, cancelamento, remoção, e-mail verificado, suspensão, paginação e notificações cobertos pelos endpoints normais.

### Etapa 3 — Amigos próximos dependentes de follow

**Objetivo:** garantir que toda associação pertença a um seguidor efetivo.

**Arquivos envolvidos:** CloseFriendController/model/factory, CloseFriendInvited, UserBlockController e migration nova.

**Implementado:** inclusão direta idempotente, 422 sem follow, FK composta que vincula proprietário/integrante ao follow correto e cascata em exclusões. Convites antigos retornam 410 e jobs legados são consumidos sem envio. Bloqueio remove vínculos/pedidos nos dois sentidos; suspensão preserva associações até reativação.

**Aceite e testes:** direcionalidade, ausência de segundo aceite/notificação de inclusão, terceiros proibidos, e-mail verificado, bloqueio e exclusão direta do follow verificados.

### Etapa 4 — Conversões, integridade e concorrência

**Objetivo:** aplicar transições sem estados parciais, preservar dados e evitar aprovação implícita de follows antigos sem acesso.

**Arquivos envolvidos:** ProfilePrivacyService, FollowService, serviços/controllers de conteúdo e migration 2026_11_16_114125_separate_profile_privacy_and_add_follower_audiences.php.

**Implementado:** locks compatíveis de usuários antes dos alvos de conteúdo; conversão transacional de perfil, conteúdo e pedidos. Follows antigos sem elegibilidade são movidos para follow_requests com participantes e datas preservados; marcações antigas ficam apenas quando aceitas e ligadas a follow preservado. SQLite reconstrói as tabelas de audiência preservando FKs, índices, triggers e sequências. Referências de associações encerradas são anuladas explicitamente, preservando o JSON das notificações. PostgreSQL adapta CHECKs e FKs sob locks. Diagnóstico de quantidades é registrado no log. Rollback destrutivo é recusado.

**Aceite e testes:** FollowerPrivacyMigrationTest valida upgrade com dados antigos em SQLite e PostgreSQL temporários, preservação de textos/IDs/timestamps/interações/denúncias/auditoria, rejeição de relações inválidas e cascatas. PostgreSQL verifica contenção entre transição de perfil, escrita de lista, aprovação e bloqueio. Teste de falha intermediária comprova rollback do perfil/conteúdo/pedidos, sem criar versões.

### Contrato e validação final

OpenAPI, README e coleção Postman foram atualizados. O CI PostgreSQL inclui a nova conversão. O frontend deve consumir ProfileVisibility binário, o valor followers para conteúdo, o estado requested/following e o gerenciamento direto de amigos próximos; os endpoints de convite anteriores retornam 410.

Validação local: PAO_DISABLE=1, FAVESPACE_TEST_POSTGRES=1 e FAVESPACE_TEST_MAILPIT=1; **251 testes, 2.056 asserções, nenhum aviso, saída 0**. Pint aprovado. Postman contra servidor HTTP e SQLite descartáveis: **31 requisições, 35 verificações, nenhuma falha**, incluindo cookies/CSRF e Bearer tokens, sem envio de relatórios ao Postman cloud. Schemas temporários foram removidos e o servidor descartável encerrado.

**Pendência operacional:** aplicar a migration nova ao banco da aplicação em operação separada, com backup verificado e coordenação dos escritores/workers. O banco da aplicação não foi resetado. O ajuste das telas do frontend acompanha o contrato publicado nesta entrega.

Consulta somente de leitura a migrate:status confirmou as migrations de 12/11/2026 aplicadas no batch 5 e apenas a migration nova de 16/11/2026 pendente.

### Complemento — Consulta de status para o formulário de listas

Adicionado `GET /api/v1/anime/lists/statuses`, antes da rota parametrizada de detalhes. Retorna os IDs e nomes persistidos, em ordem de ID e sem paginação, com autenticação, conta ativa, permissão de leitura de listas e limite de leituras existente. Não exige verificação de e-mail para consultar. O mesmo `status_id` atende listas de franquia e temporadas. OpenAPI, README e coleção Postman atualizados; a coleção obtém o ID de Completed pela consulta. Nenhuma migration ou alteração do banco da aplicação é necessária para a rota; uma instalação sem status depende do AnimeListStatusSeeder já existente.

Validação: AnimeListStatusTest, FranchiseListCrudTest e ApiContractTest passaram com **15 testes e 360 asserções**, em SQLite em memória. Pint aprovado e rota confirmada por route:list. Cobertura inclui autenticação, autorização, suspensão, consulta sem e-mail verificado, coleção vazia e uso de um ID retornado no cadastro. Alterações locais na backend, sem commit ou publicação neste complemento.


## Pesquisa e filtros para catálogo e bibliotecas — execução de 17/11/2026

**Objetivo:** fornecer busca, filtros e opções dos seletores para o frontend, incluindo a biblioteca completa de temporadas e consultas de listas acessíveis de outros usuários.

**Implementado:** listagens de animes, franquias e personagens compartilham suas consultas com as rotas /search. Correção dos filtros de franquias antes ignorados; métricas agregadas em SQL compatíveis com o resumo exibido, incluindo média arredondada, episódios totais e ano inicial. IDs relacionais, aliases/CSV legados, validação de intervalos, texto literal, ordenações permitidas, nulos ao final e desempate por ID. Pesquisa textual consome o limitador compartilhado nas coleções e opções.

Bibliotecas filtram antes dos totais/paginação, usando a nota efetiva da lista. Novas rotas /anime/lists/seasons e /anime/users/{user}/lists/seasons percorrem toda a biblioteca, preservando franchise_list_id. Escopos de acesso do perfil/lista, bloqueio, suspensão, provider e restrição adulta são reavaliados. O perfil alvo bloqueado mantém o 404 existente. Filtros da lista não truncam temporadas embutidas.

Opções adicionadas em /anime/filters, /anime/franchises/filters, /character/filters e /anime/lists/filters; gêneros/tags/estúdios em coleções locais paginadas e pesquisáveis. Opções adultas, desvinculadas e de outros providers são omitidas. A consulta de status implementada anteriormente está incluída nesta entrega e permanece compatível. OpenAPI, README e coleção Postman atualizados; CI PostgreSQL executa a mesma cobertura funcional de filtros em schemas descartáveis.

**Validação:** 50 testes específicos em SQLite/PostgreSQL passaram com 397 asserções. Suíte completa com PAO_DISABLE=1, FAVESPACE_TEST_POSTGRES=1 e FAVESPACE_TEST_MAILPIT=1: **307 testes, 2.494 asserções, nenhum aviso, saída 0**. Pint aprovado. Postman contra servidor HTTP e SQLite descartáveis: **42 requisições e 57 verificações, nenhuma falha**, incluindo opções, filtros, formulário, cookies/CSRF e Bearer. O servidor temporário foi encerrado. Nenhum relatório foi enviado ao Postman cloud.

**Operação e limites:** sem nova migration ou alteração dos dados da aplicação; schemas PostgreSQL temporários foram removidos. As telas do frontend não foram alteradas. A busca usa o suporte de caixa do banco e não implementa remoção de acentos, busca aproximada ou serviço externo. Os seletores não oferecem contagem por opção ou facets dinâmicas. A integração segue PR backend → main com checks, preservando e sincronizando as branches permanentes.


## Homologação Docker da API — execução de 18/11/2026

**Objetivo:** atender ao contrato do frontend em apps/web/DEPLOYMENT.md: HTTP api:8080 na rede externa favespace-test, API/worker em projeto separado, banco e credenciais exclusivos de homologação e autenticação Sanctum por cookies/CSRF.

**Implementado:** Dockerfile multistage para PHP 8.5 sem dependências de desenvolvimento e servidor HTTP Nginx sem root, com filesystem somente leitura. Contexto e imagem excluem .env, bancos locais, testes, factories, dependências de desenvolvimento e seeders de integração. O código PHP é somente leitura para o usuário de execução; storage e bootstrap/cache têm as permissões necessárias. Compose próprio favespace-api-test, sem portas publicadas para API/FPM/banco. PostgreSQL 17 persistente com role da aplicação sem superusuário/criação de bancos/roles e senha administrativa restrita ao serviço db. Somente api participa da rede externa do frontend. Processos PHP têm rede de saída própria; banco permanece em rede privada interna.

Worker database, reserva de 90 segundos e timeout de 60, parada coordenada de até 90 segundos e reciclagem periódica. Scheduler ativo com os agendamentos existentes e importações em massa desativadas. Mailpit com SMTP interno, interface limitada ao loopback e volume próprio. Sessões, cache, locks e fila são compartilhados no PostgreSQL; storage tem volume persistente separado. APP_KEY e senhas são exigidas na execução; nenhum segredo é gerado, incorporado à imagem ou rotacionado ao iniciar. Migrations e seeders são operações explícitas pelo serviço Artisan, sem reset automático de dados.

**Operação:** README contém instalação na VM, geração única de segredos, inicialização do banco antes de migrations/seeders, validações HTTP, túnel do Mailpit, atualização com parada dos escritores e backup. A configuração inicial usa staging sem debug, origem externa HTTP do navegador e cookies host-only; TLS público e recuperação do IP real/proxies confiáveis não foram configurados. Nenhum arquivo .env local ou banco da aplicação foi alterado.

**Validação local:** Compose válido e imagens Linux PHP, HTTP e PostgreSQL construídas. Migrations completas e seeders normais executados apenas em PostgreSQL/volumes/rede de um projeto descartável. Healthchecks HTTP/FPM e banco aprovados; processos PHP com UID 33, role da aplicação f/f/f para superuser/createdb/createrole, fila sem jobs falhos e scheduler com as tarefas esperadas. Teste HTTP em tests/docker/smoke.py passou em 19 verificações: 401 JSON, CSRF obrigatório, cadastro sem Bearer, bloqueio de escrita sem e-mail verificado, entrega real pelo worker ao Mailpit, link assinado preservando origem/porta, escrita/PATCH com cookies, persistência, logout e novo login.

Playwright contra a imagem Nginx do frontend e a API/worker/PostgreSQL Docker: login real pelo formulário, cadastro de lista, PATCH pelo formulário com nota e review, versão 2, restauração da sessão e persistência após recriar o PHP, e logout com revogação. Adicionado job Docker staging no CI para construir as imagens, aplicar migrations/seeds isolados, verificar ausência de segredos/fixtures e permissões e executar o teste HTTP real, removendo seus containers/volumes/rede ao concluir.

**Pendências externas:** instalar na VM RHEL, criar o arquivo .env.staging com valores exclusivos e estáveis, iniciar a rede compartilhada, executar a inicialização controlada e conferir o acesso pelo túnel SSH. Esta entrega não publicou o ambiente na internet e não aplicou migrations ao banco da aplicação.


## Tiers pessoais, reviews e citações de personagens — execução de 30/11/2026

**Implementado:** escalas pessoais independentes por usuário/categoria, sete faixas S/A/B/C/D/E/F (4 → E, 5 → D), limites editáveis, modo automático/manual, posição interna e revisão para conflitos 409. Notas de temporadas atualizam a classificação automática da franquia pela nota efetiva. Reconfiguração preserva escolhas manuais; exclusão de tier manualmente referenciado retorna 422. Ordenação/filtros são aplicados em SQL antes de paginar, com entradas sem tier ao final e organização interna preservada nas duas direções.

Biblioteca de personagens com nota, tier e review opcionais, unicidade por usuário/personagem, cinco audiências e conversão junto da privacidade do perfil. Formulário transacional reutiliza expected_review_id, publicações estáveis e versões; omitir/null/vazio não apaga review, e excluir a atual não promove outra. Reviews de personagens integram comentários/respostas, likes/shares, textos privados, denúncias, notificações e feed type=character_review_update. Mudanças isoladas de nota/tier não geram atividade de review. Acesso é revalidado nas consultas antes dos totais, incluindo histórico e referências previamente salvas.

Duas migrations novas preservam dados e ampliam FKs, CHECKs, índices e triggers sociais em SQLite/PostgreSQL; denúncias preservam identificação histórica após exclusões. Rollback destrutivo é recusado. Conversão e owner locks foram testados em bancos isolados. As migrations anteriores não foram reescritas.

Catálogo de citações com leitura autenticada e CRUD administrativo, permissão character.quotes.manage inicialmente exclusiva de administradores. Seeder operacional idempotente vincula a citação fornecida a AniList 88573, pt-BR, **is_spoiler=false**, preservando a quebra de linha e edições administrativas. Ausência do personagem gera aviso, sem stub ou chamada ao provider. A imagem Docker inclui esse seeder e continua excluindo os seeders de integração.

OpenAPI, opções de filtros, Resources, README, coleção Postman e checks PostgreSQL atualizados. **Validação:** suíte completa com PostgreSQL e Mailpit habilitados: 349 testes, 2.937 asserções, nenhum aviso, saída 0. Postman com servidor/SQLite descartáveis: 53 requisições, 74 verificações, nenhuma falha; sem publicação de relatórios ao Postman cloud. Cobertura inclui limites, independência das escalas, classificação manual, reclassificação, revisão/locks, ordenação, paginação/consultas, formulário/rollback/conflito, versionamento, integração social, moderação, audiências e seeders.

**Pendência operacional:** aplicar as duas novas migrations ao banco da aplicação somente em operação separada, com backup e coordenação dos escritores/workers. Não foi alterado o banco da aplicação. Frontend fora desta entrega; integração por PR backend → main após checks e sincronização das branches permanentes.

Validação Docker: imagem runtime construída; migrations e DatabaseSeeder executados em PostgreSQL/volumes/rede descartáveis; aviso esperado com Subaru ausente, seeder operacional presente e integração ausente na imagem. API/FPM, worker, scheduler e banco saudáveis. Teste HTTP real aprovado em 19 verificações, incluindo cadastro, verificação por SMTP no Mailpit pelo worker, cookies/CSRF e PATCH. Pint aprovado. O projeto Docker temporário foi removido após os testes.


## Recursos herdados do ListaAnimes — plano de 03/12/2026

**Origem:** comparação com o site antigo `ListaAnimes` (Firebase, uso pessoal). Três recursos dele não têm equivalente no FaveSpace: estatísticas com gráficos, ordem assistida numerada e aviso de spoiler nas reviews. Representações, versões de descrição e temporadas já foram cobertas por desafios, histórico de reviews e franquias. A lista adulta "Outros" fica fora por decisão de produto. Este registro autoriza só o planejamento; cada etapa é implementada após aprovação, com API na `backend` e web na `frontend`.

As três etapas são independentes entre si: não compartilham migrations, endpoints nem telas, e podem ir em PRs separados.

### Etapa 1 — Estatísticas do perfil

**Objetivo:** um painel "de todos os tempos" no perfil, substituindo a página `estatisticas` antiga: total de animes, nota média, gênero mais comum, quantidade de notas 10, distribuição de notas, nota média por gênero e quantidade por gênero.

**API:**
- `GET /users/{user}/stats` (e o próprio via `/me/stats` ou `{user}` = viewer). Serviço `LibraryStats` com agregações em SQL sobre `franchise_lists` acessíveis ao viewer (mesmos escopos de `LibrarySearch::lists`: audiência, bloqueio, suspensão, provider e restrição adulta).
- Resposta: `total`, `scored_count`, `average_score` (1 casa), `perfect_count`, `score_histogram` (faixas 1–10 inteiras, nota efetiva arredondada para baixo), `genres[]` com `{id, name, count, average_score}` ordenado por count, limitado a 12, e `status_counts`.
- Cache curto por par viewer/dono, invalidado pelo `updated_at` máximo da biblioteca do dono, como em `TasteCompatibility`.
- Arquivos: `app/Services/LibraryStats.php`, `app/Http/Controllers/Api/LibraryStatsController.php`, `app/Http/Resources/LibraryStatsResource.php`, `routes/api.php`, `openapi.json`, coleção Postman.

**Web:**
- Aba ou seção "Estatísticas" em `ProfilePage.vue` (rota `/perfil/:id/estatisticas` para link direto), com cartões numéricos e gráficos de barras em SVG/CSS próprios, sem nova dependência. Componentes em `components/ui` (`StatTile`, `BarChart`) reaproveitáveis pela retrospectiva.
- `statsApi` em `src/api/index.ts`; estados com `AsyncState`.

**Aceite:** números batem com uma contagem manual em fixture; itens privados para o viewer não entram; perfil privado sem follow retorna o mesmo 403/404 do perfil; perfil vazio mostra estado vazio sem gráfico.

**Testes:** Feature de API para agregação, nota efetiva de franquia, audiências (público/seguidores/amigos próximos/privado), bloqueio e adulto; SQLite e PostgreSQL. Vitest para normalização do gráfico (escala, faixas vazias). Playwright: abrir estatísticas do próprio perfil no seed.

**Execução (03/12/2026):** implementada como `GET /anime/users/{user}/stats` (`LibraryStats`, `LibraryStatsController`), ao lado de `/anime/users/{user}/lists` e com o mesmo filtro de acesso. Perfil privado sem follow devolve estatísticas vazias, como a biblioteca; bloqueio e suspensão dão 404 pelo middleware. Gêneros vêm da união dos gêneros das temporadas da franquia no catálogo. Sem cache: as consultas são poucas e limitadas à biblioteca de uma pessoa. Web: página `/perfil/:id?/estatisticas` com link no perfil, componentes `BarList` e `ColumnChart` e funções puras em `lib/stats.ts`. Validação: 6 testes Feature (suíte completa 359 aprovados, 58 pulados), 6 testes Vitest, Playwright com a nota salva refletida no gráfico, e conferência visual em desktop, celular e modo escuro. Postman fora: a coleção não cobre os endpoints sociais recentes.

### Etapa 2 — Ordem assistida

**Objetivo:** recuperar a ordem cronológica numerada ("#12 — Nome") da lista antiga, usando as datas já existentes em `franchise_lists` e `anime_lists` (`started_at`, `completed_at`, migration `2026_12_02_120000_add_watch_dates_to_library`).

**API:**
- Incluir `started_at` e `completed_at` em `LibrarySearch::LIST_SORTS` e `SEASON_SORTS`, com nulos ao final e desempate por id, nas duas direções.
- Permitir editar as datas no formulário (`StoreFranchiseListRequest`/`UpdateFranchiseListRequest` e equivalentes de temporada): `started_at`/`completed_at` opcionais, `completed_at >= started_at`, sem datas futuras. Hoje são preenchidas só pela mudança de status; a edição permite corrigir o passado.
- Expor as datas nos Resources da biblioteca, se ainda não expostas.

**Web:**
- Duas opções em `LibraryPage.vue`: "data de início" (`started_at`) e "data de conclusão" (`completed_at`), cada uma em ordem crescente ou decrescente. Na ordem crescente, o card mostra o número `#N` (posição global = offset + índice, já calculado no componente); itens sem a data escolhida ficam no fim, sem número.
- Campos de data no formulário de entrada da biblioteca.

**Aceite:** ordenar por data de conclusão devolve os concluídos na ordem em que terminaram e por data de início na ordem em que começaram, com os itens sem data depois; editar a data reordena; datas inválidas retornam 422.

**Testes:** Feature de ordenação/paginação estável com nulos e empates; validação das datas; Vitest para o rótulo `#N`; Playwright: trocar a ordenação e ver a numeração.

**Execução (03/12/2026):** `started_at`/`completed_at` entram em `LIST_SORTS` (e `completed_at` em `SEASON_SORTS`), com nulos ao final e desempate por id na mesma direção. Os Resources expõem as datas como AAAA-MM-DD. Criação e edição aceitam as duas datas (formato AAAA-MM-DD, sem futuro); `completed_at` exige o status Completed resultante e não pode anteceder o início, validado no `FranchiseListService`. O `TracksWatchDates` mantém uma data enviada junto da mudança de status, e as temporadas concluídas em lote recebem a mesma data da franquia. Sem migration. Web: opções "data de início" e "data de conclusão" com escolha de direção (padrão: mais antigos primeiro), número `#N` só para quem tem a data, data nos metadados e campos "Comecei em"/"Terminei em" no editor. `formatDate` passou a ler AAAA-MM-DD como dia local (antes voltava um dia no fuso do Brasil). Validação: 4 testes Feature (suíte completa 363 aprovados, 58 pulados), 5 testes Vitest, Playwright concluindo com data antiga e ordenando pela conclusão, conferência visual na prévia.

### Etapa 3 — Spoiler nas reviews

**Objetivo:** como no site antigo, onde a descrição só aparecia após "Habilitar Comentários", permitir que o autor marque a review como spoiler e que o leitor decida se vê spoilers.

**API:**
- Migration aditiva: `contains_spoilers` boolean default false em `franchise_list_reviews`, `anime_list_reviews` e `character_list_reviews` (o nome segue `review_comments.contains_spoilers`). Sem reescrever migrations antigas.
- Campo opcional `review_contains_spoilers` nos formulários de lista (franquia, temporada, personagem); a flag acompanha a versão publicada, então mudar só a flag não cria nova versão nem atividade no feed.
- Resources de review, feed e histórico expõem `contains_spoilers`.
- Preferência do leitor: `users.show_spoilers` boolean default false, em `PATCH /me/privacy` ou endpoint de preferências; exposta em `/me`.

**Web:**
- Checkbox "Contém spoilers" no formulário de review.
- Componente `SpoilerGuard` em `components/ui`: oculta o texto com "Cuidado, spoiler" e botão "Mostrar", salvo se a preferência estiver ligada. Usado em `FeedPage`, `EntryPage`, `CharacterPage`, perfil e comentários (substituindo o tratamento atual de `ReviewComments`, se for equivalente).
- Alternância "Mostrar spoilers" nas configurações.

**Aceite:** review marcada aparece oculta para leitores com a preferência desligada, inclusive no feed e no histórico; o autor vê a própria review sem bloqueio; reviews antigas ficam sem marcação.

**Testes:** Feature da flag (criação, edição só da flag sem nova versão, histórico, feed, permissões); migration em SQLite e PostgreSQL; Vitest do `SpoilerGuard`; Playwright: marcar spoiler, ver oculto com outra conta, revelar.

**Execução (03/12/2026):** migration aditiva `2026_12_03_120000_add_spoiler_flags` (`contains_spoilers` nas três tabelas de review e `users.show_spoilers`, todos `false` por padrão). `review_contains_spoilers` entra pelo `ValidatesVisibility` nos formulários de franquia, temporada e personagem. No `ReviewVersionService::apply`, a versão nova recebe o valor enviado ou herda o da versão atual; só a flag, sem texto, atualiza a versão atual sem criar outra, sem 409 e sem atividade de personagem no feed. Expostos em `FranchiseListResource`, `AnimeListResource`, `CharacterListResource`, `AnimeListReviewResource`, no feed (`review_contains_spoilers`), no histórico e em `SavedTextResource` (antes fixo em `false` para reviews). `show_spoilers` em `GET`/`PATCH /me/privacy` e no `/user`. `BackendMigrationTest` passou a aplicar a nova migration, porque o código atual grava a flag em toda versão nova. Web: `SpoilerGuard` (com a regra pura `hidesSpoiler` em `lib/spoiler.ts`) substitui as cópias de `ReviewComments` e das citações de `CharacterPage`, e cobre `ReviewBlock` (entrada, personagem, feed), versões anteriores, diário da biblioteca e capas do perfil ("Resenha com spoiler"); caixa "Contém spoiler" nos editores de anime e personagem; seção "Leitura" na Privacidade, salva na hora e refletida na sessão. Validação: 5 testes Feature (suíte completa 368 aprovados, 58 pulados), 6 testes Vitest, Playwright marcando a flag e ligando a preferência, conferência na prévia com duas contas (oculto no perfil e no feed, revelado ao clicar e direto com a preferência). Para essa conferência, a migration foi aplicada só ao SQLite descartável da prévia, com cópia antes em `apps/web/.local/preview_before_review_spoilers_20261203.sqlite`; no banco da aplicação ela continua sendo uma operação separada, com backup e writers/workers parados.

### Decisões tomadas

1. **Ordem assistida:** a biblioteca oferece as duas ordenações, por data de início e por data de conclusão.
2. **Visibilidade das estatísticas:** segue a audiência de cada item; não há opção própria.
3. **Preferência de spoilers:** salva na conta (`users.show_spoilers`), válida em todos os dispositivos.

### Futuro — importação do ListaAnimes

Confirmada para uma entrega futura, ainda não planejada em detalhe nem implementada. Leitura de teste em 03/12/2026 pela API REST do Firestore (projeto `listaanimes-ace11`), sem salvar dados:
- `animes`: 100 documentos legíveis sem login, com `ordem`, `nome`, `nota`, `generos`, `descricao`, `dataInsercao` em todos; `descricoes` (histórico) em 94; `mal_id` em 76; `imagem` em 89; `temporadas` em 2 e `personagens` em 22.
- `representacoes`: 4 documentos legíveis (`titulo`, `posicoes`, `dataCriacao`).
- `outros` e `personagens`: as regras exigem login do admin; ler essas coleções exige autenticar com a conta Google do dono ou exportar pelo console do Firebase. Correção (04/12/2026): o site antigo não usa a coleção `personagens`; os personagens ficam em `personagens_grandes` (cache do MAL) e no campo `personagens` de cada anime. Nenhum dos dois entra na importação (ver "Importação do ListaAnimes").

Pontos para o plano: casar os 76 com `mal_id` pelo catálogo local e os 24 restantes por nome com revisão manual; `ordem` alimenta `started_at`/`completed_at` só se o dono informar datas (senão, a ordem fica preservada numa posição ou nota); `descricoes` viram versões de review; a lista adulta `outros` continua fora pela restrição de conteúdo adulto.

**Operação:** a etapa 3 traz migration; aplicá-la em banco da aplicação é operação separada, com backup e coordenação de escritores/workers. Integração por PR `backend`/`frontend` → `main` com merge commit, sincronizando as branches permanentes.


## Descrições multilíngues — plano de 04/12/2026

**Origem:** as sinopses (`animes.synopsis`) e as descrições de personagens (`characters.about`) vêm do AniList/Jikan em inglês, num site em pt-BR. Muitas são cópias de terceiros (no preview, 28 de 44 sinopses terminam em "(Source: IMDB/AniDB/…)"), e as descrições trazem spoilers `~!…!~` (251 de 1686) e markdown (~600), hoje limpos só no front por `cleanAbout` (`apps/web/src/lib/format.ts`); a sinopse aparece sem tratamento. Traduzir automaticamente não resolve os direitos autorais sozinho, mas cobre o catálogo até haver textos revisados. Decisão do usuário: uma **tabela de descrições com idioma**, para permitir textos próprios do FaveSpace em pt-BR e outros idiomas no futuro. Este registro autoriza só o planejamento; cada etapa é implementada após aprovação, com API na `backend` e web na `frontend`.

### Etapa 1 — Tabela e migração dos dados

**Objetivo:** guardar descrições por item e idioma, separando o texto do provedor dos textos do FaveSpace e da comunidade.

**API:**
- Migration aditiva `descriptions`: `id`, `describable_type` (apelido curto `anime`/`character`, registrado com `Relation::enforceMorphMap`; hoje o projeto não usa morph map), `describable_id`, `language` (BCP 47, ex.: `pt-BR`, `en`, mesmo padrão de `character_quotes.language`), `text`, `origin` (`provider`/`favespace`/`community`/`machine`), `provider` (`anilist`/`jikan`, só quando `origin = provider`), `source_credit` (nulo), `has_spoilers` (default false), `status` (`pending`/`approved`/`rejected`/`replaced`; `replaced` guarda a tradução automática substituída por um texto revisado), `submitted_by` e `reviewed_by` (FK `users`, `nullOnDelete`), `reviewed_at` e timestamps.
- Índice (`describable_type`, `describable_id`, `language`, `status`) e índice único parcial garantindo **uma descrição aprovada por item e idioma** (`WHERE status = 'approved'`, suportado por PostgreSQL e SQLite). Sugestões pendentes podem ser várias.
- Modelo `Description` e relação `morphMany` em `Anime` e `Character`.
- Normalizador `DescriptionText` no servidor: remove `~!…!~` (marcando `has_spoilers`), markdown, links e `<br>`, e extrai "(Source: X)" para `source_credit`.
- Importação (`AniListClient`, `JikanClient`, `CharacterService` e comandos `Import*`): grava ou atualiza só a linha `origin = provider` em `en`; nunca altera descrições de outra origem.
- Migração de dados idempotente: copia `synopsis`/`about` existentes para `descriptions` (`en`, `provider`, `approved`), já normalizados.
- **Remoção das colunas antigas (decidido):** uma segunda migration remove `animes.synopsis` e `characters.about` depois da cópia. O `down` recria as colunas e as preenche com a linha `en`/`provider`, sem perda. DTOs (`AnimeData`, `CharacterData`) e clientes passam a entregar o texto ao serviço de descrições, não mais ao modelo.
- Compatibilidade nesta etapa: `AnimeResource`, `CharacterResource` e `FranchiseResource` continuam expondo `synopsis`/`about`, agora lidos da descrição `en` do provedor (eager loading), para a web atual seguir funcionando até a etapa 2.
- Arquivos: migrations novas, `app/Models/Description.php`, `app/Services/DescriptionText.php`, `app/Services/DescriptionService.php` (gravação pela importação), `AppServiceProvider` (morph map), `Anime.php`, `Character.php`, DTOs, clientes e comandos de importação, Resources.

**Aceite:** reimportar não altera textos `favespace`/`community`/`machine`; nunca há duas aprovadas no mesmo idioma; dados existentes copiados antes da remoção das colunas; rollback devolve os textos às colunas; contrato atual inalterado.

**Testes:** Feature do normalizador (spoiler, markdown, crédito), importação idempotente, migração de dados com up/down e índice parcial em SQLite e PostgreSQL; `BackendMigrationTest` atualizado para as novas migrations.

**Execução (04/12/2026):** migrations `2026_12_04_120000_create_descriptions_table` (tabela, índice e único parcial `descriptions_one_approved_per_language`; o `down` recusa apagar a tabela se houver texto que não seja do provedor) e `2026_12_04_120100_move_catalog_texts_to_descriptions` (copia `synopsis`/`about` limpos, sem duplicar quem já tem a descrição do provedor, e remove as colunas; o `down` recria as colunas com o texto guardado). `DescriptionText::normalize` porta a limpeza de `cleanAbout`, decodifica entidades HTML e separa o crédito final "(Source: X)" ou "[Written by X]". `DescriptionService::syncProviderText` grava só a linha `provider`/`en`, chamada por `AnimeService::upsertAnime` e `CharacterService`; sem texto no provedor, a linha do provedor sai. `Anime` e `Character` usam o trait `HasDescriptions`, carregam `providerDescription` por padrão (`$with`, uma consulta por lote, sem N+1) e respondem `synopsis`/`about` por accessor, então o contrato da API ficou igual, agora com o texto limpo. Diferenças do plano: (1) `Relation::morphMap` sem `enforceMorphMap`, porque as permissões do Spatie guardam o nome da classe do usuário; (2) os trechos `~!…!~` do provedor são removidos, como fazia `cleanAbout`, e `has_spoilers` fica `false` nessas linhas, reservado aos textos escritos para o FaveSpace; (3) a `AnimeListFactory` consulta o anime sem a descrição, para servir também aos testes de migrations antigas. Validação: 3 testes Unit do normalizador e 5 Feature (importação preservando outras origens, endpoint de personagem, único parcial, migração up/down, recusa do rollback); suíte completa com PostgreSQL isolado: 433 aprovados, 1 pulado. Pint aprovado. As migrations não foram aplicadas a nenhum banco da aplicação; na VM, aplicar com backup e escritores parados.

### Etapa 2 — Leitura na API e na web

**Depende de:** 1.

**API:**
- Resolução de idioma por `?lang=` ou `Accept-Language`, com cadeia: idioma pedido → `pt-BR` → `en`. Uma futura preferência na conta entra no topo sem mudar o contrato. Serviço `DescriptionResolver` com eager loading, sem N+1 em listas.
- `AnimeResource`, `CharacterResource` e `FranchiseResource` (pelo representante) ganham `description: {text, language, origin, provider, source_credit, has_spoilers, author}` e `description_languages`. `synopsis`/`about` saem do contrato no `openapi.json`, no mesmo par de PRs que atualiza a web.

**Web:**
- `EntryPage.vue`, `CharacterPage.vue` e `FranchiseGrid.vue` passam a usar `description`.
- Selo por origem: "Original em inglês · Fonte: AniList" (com `source_credit` quando houver), "Tradução automática", "Sugerida por …"/"FaveSpace" reaproveitando `quoteAuthor`. `SpoilerGuard` quando `has_spoilers`. Convite "Escrever em português" quando o texto exibido não estiver em pt-BR.
- `cleanAbout` deixa de ser necessário e sai após a migração.

**Aceite:** a pt-BR aprovada aparece quando existe; senão, o inglês com selo; idioma desconhecido cai na cadeia.

**Testes:** Feature da cadeia de idiomas e do contrato; Vitest do selo; Playwright na página do Subaru.

**Prioridade (09/12/2026):** vem antes das etapas 3 e 4, junto com a 2B: sem ela, nenhuma pt-BR gravada aparece no site.

**Execução (09/12/2026):**
- `DescriptionLanguages` monta a cadeia: `?lang=`, depois o primeiro idioma conhecido do `Accept-Language` (`pt`, `pt_BR` e `pt-BR` viram `pt-BR`; `en-US` vira `en`), depois `pt-BR` e `en`. A web envia `Accept-Language: pt-BR` em todas as chamadas, porque o navegador pode mandar `en`.
- `Anime` e `Character` carregam por padrão `approvedDescriptions` (uma consulta por lote, no lugar de `providerDescription`). `HasDescriptions::describeIn` escolhe o texto em memória, sem N+1.
- `DescriptionFields` monta `description` e `description_languages` em `AnimeResource`, `CharacterResource` e `FranchiseResource`; a franquia usa o representante. `synopsis` e `about` saíram das respostas, mas continuam como atributos do modelo, para uso interno.
- `author` só é preenchido em textos `community`, carregado sob demanda, porque não existem antes da etapa 3.
- O OpenAPI documenta o schema `Description`, o parâmetro `lang` nas leituras do catálogo e a saída de `synopsis`/`about`.
- Web: `DescriptionBlock` mostra o texto, o `SpoilerGuard` e o selo de origem (`descriptionBadge`: "Original em inglês · Fonte: AniList · Crédito: X", "Texto do FaveSpace · Fonte original: X", "Sugerida por …", "Tradução automática"). Ele é usado nas páginas do anime, da entrada, da temporada e do personagem; os cards do Explorar usam o texto sem spoiler. `cleanAbout` saiu, porque a limpeza já é feita no servidor.
- Fora desta entrega: o convite "Escrever em português", que depende da etapa 3.

### Etapa 2B — Importação em lote pela moderação (registrada em 09/12/2026)

**Depende de:** 1 (a web depende também da 2).

**Origem:** o dono prepara sinopses e descrições revisadas em pt-BR num chat de apoio editorial, em lotes. Elas precisam chegar a qualquer ambiente sem acesso ao servidor, sem passar pelo Git e com registro de quem aprovou. Por isso o conteúdo editorial é gravado pela própria aplicação em cada ambiente, e não por comando nem por seeder.

**API:**
- Permissão nova `descriptions.manage` em `RolesAndPermissionsSeeder`, inicialmente só para administradores, no mesmo molde de `character.quotes.manage`.
- `POST /moderation/descriptions/import` com `{dry_run, items[]}`. Cada item tem:
  - o alvo, `{type: "anime"|"character", anilist_id?, mal_id?}`, com exatamente um dos ids;
  - `language` (de início só `pt-BR`), `text`, `source_credit?` e `has_spoilers?`.
- O alvo é resolvido pelos ids externos: `source = anilist` com `external_id`, ou então `mal_id`. Os ids internos mudam de um ambiente para outro e nunca são aceitos.
- O texto passa por `DescriptionText::normalize`, que separa o crédito final quando `source_credit` não vier. Os limites (itens por lote e tamanho do texto) ficam definidos na implementação.
- **Prévia** (`dry_run: true`): nada é gravado. A resposta classifica cada item como `new` (sem pt-BR aprovada), `replace` (com o texto atual), `unchanged` (texto igual ao aprovado), `not_found` ou `invalid` (com o erro).
- **Confirmação** (`dry_run: false`): grava em uma transação, item a item:
  - linha `origin = favespace`, `status = approved`, `reviewed_by` com o moderador e `reviewed_at`;
  - a aprovada anterior do mesmo item e idioma passa a `replaced`, preservada para histórico e desfazer;
  - itens `unchanged`, `not_found` ou `invalid` não bloqueiam os demais e voltam no relatório.
- Reenviar o mesmo lote não duplica nada: os itens voltam como `unchanged`.
- O contrato vai no `openapi.json`.

**Web:**
- Aba ou página irmã de `/admin/citacoes`, visível com `descriptions.manage`.
- O moderador cola o JSON ou envia o arquivo e vê a prévia agrupada por situação: texto atual e novo lado a lado nos `replace`, e lista dos não encontrados.
- O botão "Importar" grava só depois da prévia e mostra o relatório final.

**Formato do lote** (o que o chat editorial entrega):
```json
{"items": [{"type": "anime", "anilist_id": 21, "language": "pt-BR", "text": "…", "source_credit": "Crunchyroll", "has_spoilers": false}]}
```

**Aceite:**
- A prévia nunca grava.
- Com a etapa 2 entregue, a pt-BR confirmada aparece no site.
- Nunca há duas aprovadas no mesmo item e idioma; a anterior fica `replaced`.
- O mesmo lote funciona em qualquer ambiente que tenha o item no catálogo.
- Sem a permissão, a resposta é 403.

**Testes:**
- Feature: permissão, resolução por `anilist_id`/`mal_id`, prévia sem escrita, `replace`/`unchanged`/`not_found`, idempotência e o índice de aprovada única.
- Vitest da tela de prévia.
- Playwright: importar e ver a sinopse na página do anime.

**Execução (09/12/2026):**
- `POST /moderation/descriptions/import` (`DescriptionImportController` e `DescriptionImporter`) aceita até 200 itens e textos de até 10.000 caracteres. A permissão `descriptions.manage` fica só com o papel `admin`.
- Itens com `anilist_id` e `mal_id` ao mesmo tempo, ou repetidos no lote (mesmo alvo e idioma), voltam como `invalid`.
- O crédito final "(Source: X)" do texto vira `source_credit` quando o campo não vem.
- A confirmação marca a aprovada anterior como `replaced` antes de criar a nova, numa transação.
- Web: página `/admin/descricoes` ("Sinopses" no menu de administração). O lote é colado ou enviado em arquivo, a prévia aparece agrupada por situação e o botão "Importar N itens" só fica ativo com uma prévia do texto atual. Mudar o texto descarta a prévia.
- `FrontendIntegrationSeeder` ganhou um administrador e um `mal_id` fixo no anime, para o teste de navegador.
- Validação:
  - API: suíte completa em SQLite (411 aprovados, 58 pulados) e PostgreSQL (468 aprovados, 1 pulado), com Pint. Inclui os testes novos de `DescriptionTest` e `DescriptionImportTest`.
  - Web: Vitest (80), typecheck e lint.
  - O Playwright novo (importar e ver a sinopse) não rodou localmente, porque falta o navegador do Playwright nesta máquina; fica para o CI.
  - No navegador local, conferi a sinopse e o selo na entrada, no personagem e no Explorar, e o redirecionamento de quem não é administrador.
  - Tela de importação no banco local (09/12/2026), depois de um backup (`favespace-local-before-descriptions-permission-20261209-172516.dump`) e do `RolesAndPermissionsSeeder`. A conta de teste recebeu `admin` só durante o teste.
    - Conferido: prévia com novo, não encontrado e inválido; importação; nova prévia como "sem mudança"; sinopse em pt-BR com selo na página do anime; prévia de substituição lado a lado; edição do lote desativando o "Importar".
    - O texto de teste foi apagado e o papel removido; a permissão ficou criada.
    - O teste mostrou erros por item em inglês, então o importador passou a ter mensagens próprias em português.

**Operação:** não há migration além da permissão nova no seeder, que o deploy aplica ao rodar o `DatabaseSeeder`; no banco local, rodar `RolesAndPermissionsSeeder` é uma operação separada. Importar lotes pela tela é uso normal da aplicação, como aprovar uma citação, e não exige backup a cada lote; o banco de produção é a fonte da verdade desses textos, e ambientes de teste usam apenas exemplos inventados. Integração por PR `backend`/`frontend` → `main` com merge commit, sincronizando as branches permanentes.

### Etapa 3 — Sugestão e moderação

**Depende de:** 1 (a web depende também da 2).

**API:**
- `POST /anime/{id}/descriptions` e `POST /characters/{id}/descriptions` (e-mail verificado, rate limit, uma pendente por usuário/item/idioma), `GET /me/description-suggestions` e moderação em `/moderation/descriptions` com a permissão nova `descriptions.manage`, inicialmente só de administradores.
- Aprovar substitui, em transação, a aprovada anterior do mesmo idioma; se ela for uma tradução automática, passa a `replaced`. Mesmo desenho de `CharacterQuoteController` (`suggest`, `mine`, `adminIndex`, `update`).
- Reaproveita a permissão `descriptions.manage`, a regra de substituição e a tela de moderação criadas na 2B.

**Web:**
- Diálogo "Escrever em português" a partir de `SuggestQuoteDialog.vue`; fila de moderação como aba em `QuotesAdminPage.vue` ou página irmã.

**Aceite:** sugestão não aparece antes de aprovada; a aprovação troca o texto exibido; o autor é creditado.

**Testes:** Feature de permissões, limites e concorrência da aprovação; Vitest; Playwright sugerir → aprovar → ver.

### Etapa 4 — Tradução automática com Claude

**Depende de:** 1 (o selo na web depende da 2).

**Objetivo:** cobrir o catálogo em pt-BR já no início, com tradução automática publicada com selo, substituída quando um texto revisado for aprovado.

**API:**
- SDK oficial `anthropic-ai/sdk` (PHP). Serviço `DescriptionTranslator` atrás de uma interface, para os testes usarem um fake e nunca chamarem a API.
- Modelo configurável por `DESCRIPTION_TRANSLATION_MODEL`, padrão `claude-opus-5-5`, com `effort` baixo e saída estruturada (`output_config.format`) devolvendo só o texto traduzido. Tratar `stop_reason = refusal` (descrição fica em inglês e o caso é registrado) e usar `fallbacks: "default"` (beta `server-side-fallback-2026-07-01`).
- Prompt: traduzir para pt-BR sem acrescentar nem resumir conteúdo, mantendo nomes próprios, títulos e termos japoneses como no original.
- **Liga/desliga:** `DESCRIPTION_TRANSLATION_ENABLED` (padrão `false`) em `config/services.php`. Desligado, nada é enviado à API, os jobs terminam sem efeito e o comando avisa. Chave em `ANTHROPIC_API_KEY` só no `.env`, nunca versionada; `.env.example` documenta as variáveis sem valores.
- Disparo: quando a importação cria ou muda a descrição `en` do provedor, enfileira `TranslateDescription` (fila de banco, retentativas limitadas, rate limit próprio). Só grava se o item não tiver pt-BR aprovada de outra origem; se a atual for `machine`, é retraduzida.
- Retroativo: comando `descriptions:translate {--limit=} {--dry-run}` para o catálogo existente, priorizando os itens mais adicionados/favoritados. Para volumes grandes, avaliar a Message Batches API (metade do custo, assíncrona).
- Resultado: linha `pt-BR`, `origin = machine`, `status = approved`, com `has_spoilers` e `source_credit` herdados do original.
- Só texto de catálogo é enviado ao provedor de IA; nenhum dado de usuário.

**Web:** selo "Tradução automática" (da etapa 2) com link para ver o original em inglês e o convite para escrever uma versão revisada.

**Aceite:** com a chave desligada, nenhuma chamada e nenhuma linha `machine`; ligada, a importação gera a pt-BR com selo; texto revisado aprovado substitui a tradução, que vira `replaced`; reimportar sem mudança no original não retraduz.

**Testes:** Feature com tradutor fake (liga/desliga, recusa, retradução, não sobrescrever texto revisado, comando com `--dry-run`/`--limit`); nenhum teste chama a API real.

### Decisões tomadas

1. As colunas `synopsis`/`about` são removidas na etapa 1, depois da cópia, com rollback que as restaura.
2. Tradução automática com Claude, publicada com selo "Tradução automática" e com uma configuração para ligar e desligar.
3. (09/12/2026) Sinopses e descrições revisadas são conteúdo, não código. Elas são gravadas pela aplicação em cada ambiente, pela importação em lote da 2B, e não por comando no servidor nem por seeder. O banco de produção é a fonte da verdade, e os itens são identificados pelos ids do AniList ou do MAL. As etapas 2 e 2B vêm antes da 3 e da 4.

### Decisões pendentes

1. Idiomas aceitos além de `pt-BR` e `en` (lista configurável), numa entrega futura.

**Operação:** a migration e a cópia dos dados no banco da aplicação são operação separada, com backup e coordenação de escritores/workers. Integração por PR `backend`/`frontend` → `main` com merge commit, sincronizando as branches permanentes.

## Importação do ListaAnimes — plano de 04/12/2026

**Origem:** levar para a biblioteca do dono no FaveSpace os 100 animes do site antigo `ListaAnimes` (Firebase), com status, datas de início e conclusão, nota, histórico de notas e histórico de resenhas. É uma importação única, de uso pessoal, feita por comando. Este registro autoriza só o planejamento; a implementação é feita após aprovação, na `backend`.

**Dados pessoais fora do repositório:** o export do Firebase, as decisões do dono e o arquivo normalizado ficam numa pasta local fora do repo e nunca são versionados nem copiados para fixtures. O comando recebe os caminhos por opção. Os testes usam dados inventados.

**Fora da importação (decisão do dono):** `representacoes`, a coleção `personagens`, `personagens_grandes`, o campo `personagens` de cada anime, imagens, links do animefire, gêneros (vêm do catálogo), as temporadas de Pokémon (a modelagem de temporadas ainda vai mudar) e as notas antigas da planilha do Google.

### Entrada: arquivo normalizado

As decisões do dono (status, modo e data/hora de cada anime, mais as correções por anime) já foram consolidadas num arquivo `listaanimes-importacao.json`, gerado fora do repo e revisado com o dono. O comando lê só esse arquivo; não interpreta o export bruto nem as observações em texto livre. Formato:
- `timezone`: `America/Sao_Paulo`; todas as datas vêm em ISO 8601 com deslocamento e são gravadas em UTC.
- `entries[]`: `ordem`, `listaanimes_id`, `nome`, `mal_id` (nulo em 24), `status` (`Completed`, `On Hold`, `Watching`), `started_at`, `completed_at`, `progress`, `score` (nota final; nula quando não houve nota) e:
  - `events[]` em ordem cronológica: `{at, score, text}`. Com `text`, é uma versão da resenha; com `text` nulo, é só uma mudança de nota (a resenha continua a mesma).
  - `extra_entries[]`: outras entradas da mesma franquia (um filme e um especial), com `nome`, `mal_id`, `status`, `completed_at`, `score` e `review`.

### Etapa 1 — Correspondência com o catálogo

**Objetivo:** cada entrada (e cada `extra_entries`) apontar para um `animes.id` do catálogo local, com revisão do dono antes de gravar qualquer coisa na biblioteca.

- Comando `listaanimes:match {file} {--out=}`: com `mal_id`, procura o anime local pelo id do MAL; se não existir, importa pelo fluxo já usado em `ImportAnimes`. Sem `mal_id`, busca por nome (títulos romaji/inglês/sinônimos no catálogo, e no provedor se faltar) e propõe até 3 candidatos.
- Saída: `listaanimes-correspondencias.json` (fora do repo) com `ordem → anime_id` e a confiança; casos ambíguos ficam sem escolha e o dono preenche. A importação recusa rodar enquanto houver entrada sem `anime_id`.
- Também lista quando duas entradas caem na mesma franquia, porque viram uma franquia só com várias temporadas.

**Aceite:** os 76 com `mal_id` casam sem intervenção (ou são importados do provedor); os 24 restantes têm candidato revisado; nada é gravado na biblioteca nesta etapa.

**Execução (04/12/2026):** comando `listaanimes:match {file} {--out=} {--force}` com o serviço `ListaAnimesMatcher`, só leitura. Desvio do plano: sem busca no provedor, porque o catálogo local já tem os 76 `mal_id` (todos com franquia); um `mal_id` ausente cai na busca por nome. A busca por nome compara título, inglês e japonês sem acentos, caixa e pontuação: só um título idêntico e único é escolhido sozinho (`name_exact`); os demais recebem até 3 candidatos pela proporção de palavras em comum, desempatados pela popularidade. Títulos em outra escrita ficam fora da comparação, porque ao virar ASCII se reduzem a fragmentos (o japonês de Shippuuden virava "naruto"). A saída já existente não é sobrescrita sem `--force`, para não perder escolhas feitas à mão. No arquivo real: 76 pelo `mal_id`, 17 por nome idêntico e 9 para escolher; nenhuma franquia repetida. Validação: 3 testes Feature (suíte completa com PostgreSQL 436 aprovados, 1 pulado).

### Etapa 2 — Importação na biblioteca

**Objetivo:** criar a biblioteca do dono a partir dos dois arquivos, preservando as datas reais.

- Comando `listaanimes:import {user} {file} {matches} {--dry-run}`; `--dry-run` mostra o que seria criado e as validações, sem gravar.
- Para cada entrada, em transação por entrada: `FranchiseList` da franquia do anime (status, `started_at`, `completed_at`, `score`), `AnimeList` da temporada casada (status, `progress`, `completed_at`, `score`) e as `extra_entries` como outras `AnimeList` da mesma franquia, com a própria nota e resenha.
- Histórico: cada evento com `text` vira uma versão de `FranchiseListReview` na mesma `ReviewPublication`, com `created_at`/`updated_at` = `at`; a última vira a atual. Cada evento com nota gera `FranchiseListScore` com a data do evento (e `AnimeListScore` na temporada). Evento só de nota não cria versão de resenha.
- Sem efeitos sociais: a importação não gera notificações, itens de feed nem atividade de review (grava pelos modelos com as datas originais, sem passar pelo fluxo do formulário que publica atividade). Não altera `updated_at` de outras entradas.
- Visibilidade das resenhas e do histórico: a padrão da conta do dono (decisão 5).
- Conflitos: se o dono já tiver a franquia na biblioteca, a entrada é pulada e listada no relatório; não sobrescreve nada. Rodar duas vezes não duplica.
- Validação antes de gravar: conclusão não anterior ao início, `Completed` com `completed_at`, notas na escala do site (0 a 10, uma casa decimal, como no `StoreFranchiseListRequest`) ou nulas, eventos em ordem.
- Relatório final: criados, pulados (com motivo) e a ordem assistida resultante (`#N` por `completed_at`) para conferir com a `ordem` 1–100 do ListaAnimes.

**Aceite:**
- A ordem por data de conclusão reproduz a ordem do ListaAnimes, com as correções combinadas: Black Clover depois de Wistoria (conclusão em 01/01/2026) e os itens em pausa ou assistindo fora da numeração.
- O histórico de resenhas mostra as versões nas datas reais, e o histórico de notas mostra as mudanças só de nota.
- Nenhuma notificação ou item de feed é criado.
- Reexecutar não muda nada.

**Testes:** Feature com arquivo inventado: criação com histórico e datas, evento só de nota, `extra_entries` na mesma franquia, entrada sem nota, pausa com progresso e sem conclusão, conflito com franquia existente, `--dry-run` sem gravação, idempotência, ausência de notificações/feed e recusa com correspondência pendente; SQLite e PostgreSQL.

**Execução (05/12/2026):** comando `listaanimes:import {user} {file} {matches} {--dry-run}` com o serviço `ListaAnimesImporter`. Primeiro confere os dois arquivos inteiros (status, datas ISO com fuso, conclusão só em Completed e não antes do início, notas de 0 a 10 com uma casa, eventos em ordem, resenha obrigatória em concluído como no formulário, extras na mesma franquia, franquia repetida) e não grava nada se houver erro. Depois grava cada entrada numa transação: a franquia com a visibilidade padrão da conta, as temporadas como no formulário (concluir a franquia conclui todas, na data da franquia; em pausa ou assistindo, só a temporada escolhida recebe status e progresso), as versões de resenha e o histórico de notas com as datas dos eventos (a nota só entra quando muda, como em `recordScoreHistory`) e as extras como temporadas com nota, resenha e conclusão próprias. Datas são gravadas no fuso da aplicação (`America/Sao_Paulo`). A franquia fica com `created_at` na primeira atividade e `updated_at` na última, então o feed não a sobe. `--dry-run` roda tudo numa transação desfeita. Desvios do plano: a temporada casada não recebe nota nem resenha própria (ficam na franquia, para não duplicar), e as correspondências passaram a levar `source` + `external_id`, usados antes do `anime_id`, que só vale no banco onde foram geradas. Validação: 4 testes Feature (suíte completa com PostgreSQL 440 aprovados, 1 pulado).

**Primeira importação (05/12/2026):** no PostgreSQL local (catálogo completo, a prévia SQLite tem só 44 animes), na conta do dono, depois de `pg_dump` em `Documents/Testes/site/backups/` e das 10 migrations pendentes desse banco. Simulação e importação: 100 criadas, 0 puladas; 125 versões de resenha, 123 notas no histórico, nenhuma notificação; a ordem assistida só muda no Black Clover, como combinado. Depois da conferência (06/12/2026), o dono passou Iruma-kun para "assistindo" (início na primeira resenha, só a primeira temporada assistindo); o arquivo de importação foi corrigido igual, para a importação na VM.

### Decisões tomadas

1. Datas: a maioria como data de conclusão; em pausa e assistindo usam a data registrada como início. Empate de data/hora segue a `ordem` do ListaAnimes.
2. Resenhas sem data entram na data de inserção no ListaAnimes, ou na data escolhida pelo dono quando ela é anterior (itens 1 a 7).
3. Representações, personagens e temporadas de Pokémon não entram; o filme e o especial citados pelo dono entram como temporadas da franquia.
4. As 10 notas antigas da planilha do Google não entram no histórico.
5. Visibilidade das resenhas importadas e do histórico: a padrão da conta do dono (04/12/2026).
6. Ambiente: primeiro no banco descartável da prévia local, para conferência na tela; depois na VM de homologação, com backup e `--dry-run` antes (04/12/2026).

**Operação:** a Etapa 2 grava no banco da aplicação; rodar com backup antes e sem outros escritores, primeiro com `--dry-run`. Integração por PR `backend` → `main` com merge commit, sincronizando as branches permanentes.

## Anime principal das franquias — plano de 06/12/2026

**Origem:** a franquia mostra capa, título e sinopse do seu anime principal (`franchises.representative_anime_id`), escolhido em `FranchiseService::pickRepresentative` a cada `anime:rebuild-franchises` (agendado a cada 15 minutos). A regra atual pega, entre os membros sem `PREQUEL`, o de estreia mais antiga, sem olhar o tipo. Por isso especiais, comerciais e filmes viram o principal: o Black Clover aparece como "Black Clover: Jump Festa 2016 Special" (especial de 2016, antes da série de TV de 2017), e o Jujutsu Kaisen como "Jujutsu Kaisen 0", porque o filme é o `PREQUEL` da série. No catálogo local, 389 franquias que têm série de TV têm outro tipo como principal; 11 delas estão na biblioteca importada do ListaAnimes (Horimiya, Dungeon Meshi, Tokyo Ghoul, Kanojo Okarishimasu, Black Clover, entre outras). Este registro autoriza só o planejamento; a implementação é na `backend` e, na Etapa 2, também na `frontend`.

### Etapa 1 — Regra automática por tipo

**Objetivo:** o principal ser a primeira temporada de TV sempre que a franquia tiver uma.

- `pickRepresentative` escolhe primeiro o grupo de tipo mais forte presente na franquia: (1) `TV` e `TV_SHORT`; (2) `ONA`; (3) `MOVIE`; (4) `OVA`, `SPECIAL`, `MUSIC` e sem tipo.
- Dentro do grupo, vale a regra de hoje restrita ao grupo: os membros sem `PREQUEL` dentro do mesmo grupo, pela estreia mais antiga, depois `external_id` e `id`. Assim o filme 0 não tira a série do Jujutsu Kaisen. Se nenhum membro do grupo estiver livre de `PREQUEL`, vale a estreia mais antiga do grupo.
- A consulta dos membros passa a trazer `type`. O título e o título em inglês da franquia continuam seguindo o principal; o recálculo já atualiza os dois.
- Nada muda nas bibliotecas: `franchise_lists` e as temporadas apontam para a franquia, não para o principal. Mudam a capa, o título e a sinopse mostrados.
- Relatório do recálculo: quantas franquias trocaram de principal.

**Aceite:** Black Clover mostra "Black Clover" (TV 2017) com título da franquia "Black Clover"; Jujutsu Kaisen mostra a série de 2020; franquias só com filmes ou só com OVAs continuam com o mais antigo do grupo; um segundo recálculo não troca nada.

**Testes:** Feature do `anime:rebuild-franchises` com franquias inventadas: especial antes da TV, filme `PREQUEL` da TV, franquia só de filmes, franquia sem tipo e reexecução estável; SQLite e PostgreSQL. Os testes atuais de recálculo (`FranchiseRebuildFavoritesTest` e os que usam `representative_anime_id`) continuam passando.

**Execução (06/12/2026):** `pickRepresentative` usa os grupos `REPRESENTATIVE_TYPE_GROUPS` e considera só os `PREQUEL` dentro do grupo escolhido; o recálculo informa quantas franquias trocaram de principal. Desvio da decisão 1: o dono pediu ONA junto com a TV, mas no recálculo do banco local isso manteve comerciais e extras curtos (Dungeon Meshi CM, Kanojo Okarishimasu: Date Movie, Arifureta Picture Drama) como principais, porque o tipo ONA também cobre esses vídeos e eles estreiam antes da série. Ficou TV e TV_SHORT, depois ONA, depois filme: uma série só da internet continua passando na frente dos filmes, e a TV passa na frente dos extras. No PostgreSQL local (backup antes em `Documents/Testes/site/backups/`), nenhum anime mudou de franquia; nenhuma franquia com série de TV ficou com outro tipo como principal; na biblioteca do dono sobraram 4 principais fora da TV, todas franquias sem TV (3 séries ONA e o filme Koe no Katachi). Validação: 3 testes Feature (suíte completa com PostgreSQL 443 aprovados, 1 pulado).

### Etapa 2 — Escolha manual pela moderação (depende da 1)

**Objetivo:** corrigir as exceções que a regra não acerta, sem que o recálculo de 15 em 15 minutos desfaça a correção.

- Migration aditiva em `franchises`: `representative_locked_at` e `representative_locked_by` (FK de usuários, `nullOnDelete`). Com trava, o recálculo mantém o principal escolhido enquanto ele continuar na franquia; se o anime sair da franquia, a trava é desfeita e a regra automática volta a valer.
- `PATCH /moderation/franchises/{franchise}/representative` com `anime_id` (precisa ser membro) ou `null` para destravar; permissão nova `franchises.manage`, inicialmente só administradores. Contrato no `openapi.json`.
- Web: na página da franquia, para quem tem a permissão, uma ação "Definir como principal" em cada temporada e "Voltar ao automático" quando travado.

**Aceite:** a escolha manual aparece logo e sobrevive ao recálculo; destravar volta à regra; sem permissão, 403.

**Testes:** Feature da permissão, do recálculo respeitando a trava e da trava desfeita quando o anime sai da franquia; Vitest da ação; Playwright escolher → recalcular → continua.

### Decisões tomadas

1. Tipos: ONA conta como série, à frente dos filmes (06/12/2026); na execução ficou logo atrás da TV (ver Execução da Etapa 1).

### Decisões pendentes

1. Se a Etapa 2 entra agora ou fica para quando aparecer uma exceção real depois da Etapa 1.

**Operação:** a Etapa 1 não tem migration; o próprio recálculo agendado aplica a regra nova após o deploy. A Etapa 2 tem migration aditiva, aplicada no banco da aplicação como operação separada, com backup e coordenação de escritores/workers. Integração por PR `backend`/`frontend` → `main` com merge commit, sincronizando as branches permanentes.

## Temporadas e extras na página do anime — plano de 08/12/2026

**Origem:** a biblioteca guarda cada temporada da franquia (`anime_lists`) com status, progresso, nota, resenha com versões e histórico próprios, e a API já expõe isso (`GET /anime/lists/{franchiseList}` com `seasons`, `PATCH .../seasons/{animeList}`, histórico e visibilidade das resenhas da temporada). O site não mostra nada disso: a página do anime na biblioteca (`EntryPage.vue`) só tem a franquia inteira. Assim, filmes, OVAs e especiais (inclusive os importados do ListaAnimes, como os filmes Sword Art Online: Ordinal Scale e Demon Slayer: Castelo Infinito) ficam gravados sem aparecer. O dono quer os conteúdos da franquia separados por tipo, na mesma página, para ver e avaliar cada um. Este registro autoriza só o planejamento; a web é na `frontend` e os ajustes de API na `backend`.

**Agrupamento:** o mesmo da escolha do anime principal (`FranchiseService::REPRESENTATIVE_TYPE_GROUPS`): Temporadas (`TV`, `TV_SHORT`, `ONA`), Filmes (`MOVIE`), OVAs e especiais (`OVA`, `SPECIAL`) e Outros (`MUSIC` e sem tipo, recolhido por padrão). Dentro de cada grupo, pela estreia.

### Etapa 1 — Ajustes na API (backend)

**Objetivo:** a página conseguir mostrar e editar cada item sem chamadas extras por temporada.

- Conferir que `seasons` do `show` traz tudo o que a aba usa (tipo, episódios, estreia e capa do anime; status, progresso, nota, resenha atual visível e `completed_at`) e ordenar as temporadas pela estreia na própria resposta.
- Data de conclusão da temporada: hoje o `PATCH .../seasons/{animeList}` não aceita `completed_at` (a data só é gravada ao concluir a franquia ou pela importação). Aceitar `completed_at` opcional, com as mesmas regras da franquia (só em concluído, não antes do início, não no futuro), e preencher com a data atual ao concluir uma temporada sem data.
- Resenha de temporada no feed (decisão 2): migration aditiva `anime_lists.review_updated_at`, gravada quando o `PATCH` da temporada cria uma versão de resenha, como `character_lists.review_updated_at`. O feed ganha o tipo `season_review_update` (`anime_lists` de quem a pessoa segue, com a franquia visível e a resenha atual visível, por `review_updated_at`), com usuário, franquia, temporada (título, tipo, capa), status, nota, resenha e contadores sociais, como o item de personagem. Para não duplicar, a nova versão de resenha da temporada deixa de subir o card da franquia (`$list->touch()` só quando não houve resenha nova); status e nota da temporada continuam subindo a franquia, como hoje. Curtidas, comentários e notificações já funcionam para resenhas de temporada (`reviews/anime/{id}`).
- Preenchimento: as temporadas que já têm resenha recebem `review_updated_at` na data da versão atual, sem subir nada no feed.
- Contrato no `openapi.json` para os campos novos ou explicitados e para o novo item do feed.

**Aceite:** a resposta do `show` tem as temporadas em ordem de estreia com o tipo; concluir uma temporada grava a data; uma resenha nova de temporada aparece no feed de quem segue, uma vez, e respeita a visibilidade; os outros campos continuam iguais.

**Testes:** Feature do `show` (ordem e campos), do `PATCH` da temporada (data de conclusão, recusa de data inválida, regra atual de franquia concluída) e do feed (item de temporada, visibilidade da franquia e da resenha, sem item duplicado da franquia); SQLite e PostgreSQL.

**Execução (08/12/2026):** as temporadas do `show` saem pela estreia quando os animes estão carregados (nas listagens sem os animes, a ordem fica como está, para não buscar um a um). O `PATCH` da temporada aceita `completed_at` (exige Completed; concluir sem data continua gravando o dia, pelo `TracksWatchDates`). Uma versão nova de resenha grava `anime_lists.review_updated_at` e não sobe a franquia; o feed ganhou `season_review_update`. A importação do ListaAnimes grava `review_updated_at` das extras na data original. Não foi preciso mudar a ordem nem os campos das temporadas no `AnimeResource`: tipo, episódios, estreia e capa já vinham. Migration aplicada no PostgreSQL local depois de backup; o preenchimento marcou só a resenha do Ordinal Scale (30/08/2025). Validação: 2 testes Feature novos e uma verificação a mais na importação (suíte completa com PostgreSQL 445 aprovados, 1 pulado).

### Etapa 2 — Aba "Temporadas e extras" (frontend; depende da 1)

**Objetivo:** ver e avaliar cada temporada, filme, OVA e especial na página do anime.

- Nova aba em `EntryPage.vue`, entre "Visão geral" e "Personagens", com os blocos do agrupamento; blocos vazios não aparecem.
- Cada item: capa, título, ano, episódios e o registro do dono (status, progresso, nota e se tem resenha), reaproveitando `StatusPill`, `CoverImage` e o formato de nota existente.
- Na própria biblioteca: botão "Avaliar" em cada item, abrindo um diálogo de temporada com status, progresso, nota, resenha e visibilidade (a base é o diálogo da franquia), e o histórico de versões da temporada. Mantém a regra da API: com a franquia concluída, a temporada não sai de concluída.
- Na biblioteca de outra pessoa: só leitura, com as resenhas que a visibilidade permite.
- "Visão geral" ganha um resumo ("4 temporadas · 1 filme · 3 especiais") com link para a aba; a nota e a resenha da franquia continuam como estão.

**Aceite:** o Sword Art Online importado mostra as séries em Temporadas e o Ordinal Scale em Filmes, com nota e resenha do filme; avaliar uma temporada atualiza só ela; na biblioteca de outra pessoa não há botões de edição.

**Testes:** Vitest do agrupamento e do diálogo; Playwright abrir a aba → avaliar um filme → ver a nota e o histórico.

- Feed: card do novo item de temporada ("avaliou o filme X de Y"), reaproveitando o card de resenha da franquia.

**Execução (08/12/2026):** na `frontend`, `lib/seasons.ts` agrupa pelos mesmos tipos da API e monta o resumo; a aba "Temporadas e extras" em `EntryPage.vue` usa `SeasonItem.vue` (registro, "Ler resenha" com curtidas, comentários e versões anteriores, buscadas só ao abrir) e `SeasonEditor.vue` (status, episódios vistos, conclusão, nota, resenha e spoiler; com a franquia concluída, o status fica travado em Completo). "Outros" usa `<details>` recolhido. O `FeedCard` mostra `season_review_update` como "escreveu sobre o filme X de Y". Na `backend`, o `show` e o `PATCH` da temporada passaram a carregar as capas (`anime.images`), que faltavam, e o `FrontendIntegrationSeeder` ganhou um filme na franquia de teste com as temporadas criadas. Validação: Vitest do agrupamento (66 testes no total), lint, typecheck e Playwright com as duas branches juntas numa pasta temporária (2 testes: o existente e avaliar um filme → ler a resenha na biblioteca de outra pessoa, sem botões de edição); conferido no navegador com uma conta de teste local. Observação: ONAs curtos (pilotos, prévias) aparecem em Temporadas, consequência de ONA contar como série.

### Etapa 3 — Página do anime fora da biblioteca (frontend; depende da 2)

**Objetivo:** qualquer pessoa ver os conteúdos de uma franquia, mesmo sem tê-la na biblioteca (decisão 1).

- Nova rota `/anime/:id` com a página do catálogo, a partir de `GET /anime/franchises/{id}` (já traz as temporadas): apresentação, sinopse, informações, personagens e a mesma aba "Temporadas e extras", só leitura, com o botão de adicionar à biblioteca.
- Explorar, busca, feed e coleções passam a abrir essa página; quem já tem a franquia é levado para a página da própria biblioteca.

**Aceite:** sem a franquia na biblioteca, a página mostra os blocos por tipo; adicionar leva à página da biblioteca.

**Testes:** Vitest da rota e do redirecionamento; Playwright explorar → abrir → ver os blocos → adicionar.

**Execução (08/12/2026):** na `backend`, `GET /anime/franchises/{id}` ganhou `viewer_list_id` (a entrada de quem vê, ou `null`; só no detalhe, não na listagem), para a página saber se leva à biblioteca sem ler a biblioteca inteira; o seeder de integração devolve `franchise_id`. Na `frontend`, a rota `/anime/:id` (`AnimePage.vue`) mostra apresentação, nota média do catálogo, sinopse, informações, personagens e a aba "Temporadas e extras" só leitura (`CatalogSeasonItem.vue`), com "Adicionar à biblioteca", favoritar e coleção; quem já tem a franquia é levado à entrada (`ownedEntryRoute`, exceto se a entrada acabou de ser removida e espera o "Desfazer"). Os blocos por tipo viraram `SeasonGroupList.vue`, usado também pela `EntryPage.vue`. Passam a abrir a página do anime: as capas do Explorar (a capa; o botão continua "Adicionar"), o anime sorteado do destaque, o carrossel da temporada entre amigos e os animes das coleções. O feed continua levando à entrada de quem escreveu, porque o item é a avaliação daquela pessoa; o link "em {anime}" da página do personagem continua na busca, porque o personagem não traz o id da franquia. Validação: Feature do `viewer_list_id` (suítes completas: SQLite 389 aprovados e 58 pulados; PostgreSQL 446 aprovados e 1 pulado); Vitest da rota e do redirecionamento (70 testes no total), lint e typecheck; Playwright com as duas branches juntas numa pasta temporária (3 testes, incluindo explorar → abrir → ver os blocos → adicionar → voltar ao catálogo e cair na entrada); conferido no navegador com a conta de teste local (Black Clover pelo catálogo e o redirecionamento do Sword Art Online).

### Decisões tomadas

1. A aba aparece para todos, inclusive para quem ainda não tem a franquia na biblioteca (08/12/2026).
2. A resenha de uma temporada vai para o feed, como a da franquia (08/12/2026).

**Operação:** a Etapa 1 tem uma migration aditiva (`anime_lists.review_updated_at`), aplicada no banco da aplicação como operação separada, com backup e coordenação de escritores/workers. Integração por PR `backend`/`frontend` → `main` com merge commit, sincronizando as branches permanentes.

## Franquias separadas e relacionadas — plano de 08/12/2026

**Origem:** o `anime:rebuild-franchises` une por union-find todo anime ligado por relação de continuidade do provider (`FranchiseService::CONTINUITY_TYPES`); uma ligação basta para juntar obras diferentes. No catálogo local, a franquia "NARUTO" tem 30 animes, Boruto incluído (a série Boruto e um especial têm o Shippuden como `PREQUEL`), e "Pocket Monsters" tem 131: Ash, Horizontes (2023), Concierge, Evolutions, Hakumei no Tsubasa, unidos por `ALTERNATIVE` e `PARENT`. O dono quer obras diferentes como franquias próprias, ligadas como relacionadas, para nota, resenha e progresso serem independentes. API na `backend`, web na `frontend`.

### Etapa 1 — Cortes no recálculo (backend)

**Objetivo:** separar franquias por uma lista versionada de exceções, sem depender de regra automática.

- `config/franchise_splits.php`, por provider e `external_id` (os ids locais mudam entre ambientes): `cuts` (pares de animes cuja ligação o recálculo ignora, nos dois sentidos, com o motivo) e `separate` (pares que precisam terminar em franquias diferentes).
- O recálculo pula as ligações cortadas, avisa sobre corte sem ligação no catálogo e falha, sem gravar nada, se um par de `separate` continuar junto (por exemplo, uma ligação nova importada que junta de novo).
- `--dry-run`: faz o recálculo numa transação desfeita no fim e relata para onde cada anime iria.
- Temporadas órfãs: numa divisão, as temporadas de uma entrada cujo anime foi para outra franquia são apagadas quando são só stubs, e movidas para a entrada da pessoa na nova franquia (criada se faltar) quando têm registro próprio (nota, progresso, resenha, notas por critério, tier ou status próprio). A nota e a resenha da franquia ficam na entrada antiga.
- Cortes iniciais: Boruto (o filme de 2015 e os especiais junto da série) separado de Naruto; Pokémon do Ash, Horizontes e os spin-offs grandes (Concierge, Evolutions, Hakumei no Tsubasa) separados entre si.

**Aceite:** Naruto e Boruto em franquias diferentes, Naruto mantém o id; Pokémon dividido como acima; segundo recálculo sem mudanças; nenhuma temporada numa entrada de outra franquia.

**Testes:** Feature com grafo inventado: corte, falha do `separate`, aviso de corte sem ligação, `--dry-run` sem escrita, stub apagado e temporada com registro movida; SQLite e PostgreSQL.

### Etapa 2 — Franquias relacionadas (backend e frontend; depende da 1)

- O detalhe da franquia (`GET /anime/franchises/{id}`, não a listagem) ganha `related_franchises`: as franquias ligadas por relação de continuidade entre membros, com capa, título, ano e o tipo da ligação (`prequel`, `sequel` ou `related`). Contrato no `openapi.json`.
- Web: seção "Franquias relacionadas" na visão geral da página do anime e da entrada da biblioteca, levando à página do anime.

**Aceite:** Naruto mostra Boruto como continuação e Boruto mostra Naruto como anterior.

**Testes:** Feature do contrato; Vitest do componente; Playwright com o seeder de integração.

**Execução (08/12/2026):** na `backend`, `config/franchise_splits.php` tem 2 cortes de Naruto/Boruto e 12 de Pokémon, e 11 pares em `separate`. Além de Concierge, Evolutions e Hakumei no Tsubasa, saíram do Pokémon do Ash o POKÉTOON (é a única ponte entre Ash e Horizontes), Pokémon Generations e Pocket Monsters: THE ORIGIN. O `FranchiseService::rebuild` pula as ligações cortadas, avisa sobre corte sem ligação e falha antes de gravar se um par de `separate` continuar junto. `--dry-run` desfaz a transação no fim e relata para onde cada anime iria (na simulação, a falha do `separate` vira aviso). Depois de atualizar as franquias, o recálculo apaga os stubs que mudaram de franquia e move as temporadas com registro para a entrada da pessoa na franquia nova. O detalhe da franquia ganhou `related_franchises`. Na `frontend`, `RelatedFranchises.vue` aparece na visão geral de `AnimePage.vue` e de `EntryPage.vue`. A simulação no banco local mostrou 42 animes em 8 franquias novas: Boruto com o filme de 2015 e os especiais; Pokémon Horizontes com os curtas e clipes ligados a ele; Concierge; POKÉTOON; Evolutions; Hakumei no Tsubasa; Generations; THE ORIGIN. Naruto e Pokémon (Ash) mantêm o id. Desvio do aceite: o AniList não liga Horizontes direto à série do Ash, então o Pokémon do Ash mostra o POKÉTOON e os spin-offs como relacionados, e não o Horizontes. Aplicado no PostgreSQL local depois de backup (`backups/favespace-local-before-franchise-splits-20261208-193054.dump`), com 42 animes em 8 franquias novas; um segundo recálculo não muda nada. A primeira aplicação criou por engano oito entradas na biblioteca do dono: Boruto, Pokémon Horizontes, Concierge, POKÉTOON, Evolutions, Hakumei no Tsubasa, Generations e THE ORIGIN. A causa: toda temporada tem uma linha em `review_publications`, mesmo sem resenha, e ela tinha sido contada como registro próprio. A regra foi corrigida (só contam resenhas em `anime_list_reviews` e notas por critério), e as oito entradas, só com temporadas vazias, foram apagadas, que é o resultado que a regra correta daria. A biblioteca do dono voltou às 100 entradas. Validação: 5 testes Feature dos cortes e 1 do contrato (suítes completas: SQLite 394 aprovados e 58 pulados; PostgreSQL 451 aprovados e 1 pulado); Vitest 72; lint e typecheck; Playwright com as duas branches juntas (3 testes, incluindo ir e voltar entre a franquia e a continuação).

**Dragon Ball × One Piece (08/12/2026):** a franquia "Dragon Ball" tinha 106 animes, com todo o One Piece, porque os curtas do festival de Annecy (2021) de cada série se ligam como `PARENT`. Cortada essa ligação, o One Piece (61 animes) virou franquia própria. A entrada do dono era, na prática, de One Piece (progresso 31 na série, em espera, nota 6) dentro da franquia mista. Por isso entrou uma regra nova: quando todo o registro próprio de uma entrada vai para uma mesma franquia nova e nada fica na antiga, a entrada inteira muda de franquia, com nota, status e resenha, desde que a pessoa ainda não tenha entrada lá. Também a ligação entre franquias passou a ser só `prequel`, `sequel` ou `related`: `PARENT` e `SIDE_STORY` ligam até crossovers e curtas promocionais, e o One Piece aparecia com Dragon Ball como "spin-off". Aplicado no PostgreSQL local depois de backup (`backups/favespace-local-before-dragonball-onepiece-20261208-194351.dump`); a entrada virou One Piece e a biblioteca continua com 100 entradas. Validação: suítes completas SQLite 396 aprovados e 58 pulados, PostgreSQL 453 aprovados e 1 pulado; Vitest 72, lint e typecheck. Pendência: revisar as maiores franquias do catálogo, que podem ter junções parecidas (Lupin III com 134 animes, "Kidou Senshi V Gundam" com 133, Fate/Zero e Idolm@ster Xenoglossia com 46).

**Revisão das franquias grandes (08/12/2026):** revisadas as franquias com 25 animes ou mais. Junções de obras diferentes foram separadas: Lupin III (Detetive Conan, Magic Kaito, Cat's♥Eye, YAIBA; os crossovers ficam com Lupin), Cyborg 009 (Devilman, Mazinger, Getter Robo), Monogatari (Nisekoi), Captain Harlock (Galaxy Express 999, Queen Millennia, Gun Frontier), Minky Momo (Creamy Mami, Persia, Magical Emi, Pastel Yumi), Cardfight!! Vanguard (Bermuda Triangle, Ghost Meets Gal!), BanG Dream! (ARGONAVIS) e Tenchi Muyou! (Pretty Sammy, Sasami, Dual!). Por decisão do dono, as sagas ficam uma franquia por série: Gundam, Fate, Precure (com os filmes All Stars à parte), Digimon, Love Live!, Idolm@ster, Pretty Series e Macross; em Vanguard, cada geração. Os cortes foram gerados a partir das séries principais de cada franquia (cada anime vai à série mais próxima pelas ligações de continuidade) e estão em `config/franchise_splits.php`, com um par `separate` por série. Aplicado no PostgreSQL local depois de backup (`backups/favespace-local-before-big-franchise-review-20261208-201613.dump`): 469 animes em 102 franquias novas, nenhuma na biblioteca do dono (continua com 100 entradas), nenhuma temporada fora da franquia da entrada, e a nova simulação não muda nada. Suíte SQLite: 396 aprovados e 58 pulados. Pendências: algumas franquias novas têm como principal um filme ou especial (Galaxy Express 999 como "Maetel Gaiden", Macross Zero como "ALL THAT VF") e algumas antigas mantêm título estranho ("V Gundam" para Gundam UC), pela regra atual de representante; franquias com menos de 25 animes não foram revisadas.

**Anime principal pela estreia (08/12/2026):** o principal de uma franquia passou a ser, no grupo de tipo mais forte, o que estreou primeiro. Antes vencia quem não tinha `PREQUEL` no grupo, e uma prequela feita depois roubava o lugar ("V Gundam" em Gundam UC, "Nekomonogatari (Kuro)" em Monogatari, "Maetel Gaiden" em Galaxy Express 999). Também deixam de ser candidatos os resumos (alvo de um `SUMMARY` com no máximo os episódios da origem; o limite evita que uma prévia apontando para a série a desqualifique) e uma ONA de um episódio deixa de contar como série. `COMPILATION` não entra porque o catálogo usa em sentidos diferentes. Aplicado no PostgreSQL local depois de backup (`backups/favespace-local-before-representatives-20261208-202159.dump`): 94 franquias trocaram de principal, nenhuma na biblioteca do dono, nenhum anime mudou de franquia. Validação: SQLite 397 aprovados e 58 pulados; PostgreSQL 454 aprovados e 1 pulado.

**Primeira temporada na internet (23/12/2026):** a segunda temporada na TV passava na frente da primeira quando esta era ONA ("Witch Hat Atelier Season 2", "SAKAMOTO DAYS 2nd Season"). Uma ONA com mais de um episódio, que estreou antes e continua numa série de TV (direto ou por outras ONAs), agora concorre junto com a TV; vale a estreia mais antiga. Comparação só de leitura no catálogo local: 20 de 14.388 franquias trocariam de principal, uma delas na biblioteca do dono. Kemurikusa iria para a versão independente de 2018 e ficou como exceção em `web_extras`, em `config/franchise_splits.php`, com a série de TV de 2019: são 19 trocas.

**Revisão das franquias menores (08/12/2026):** candidatas achadas por franquias com duas ou mais séries (TV, TV curta ou ONA) cujos títulos não têm palavra relevante em comum; das 145, ficaram 40 com obras realmente diferentes. Separadas as junções por crossover, colaboração ou anúncio (Neverland × NIGHT HEAD, Inazuma Eleven × Danball Senki, My Melody × Jewelpet, Perman × Hattori-kun, Ponkotsu Quest × VINLAND SAGA, Hibike! Euphonium × Kakushigoto, entre outras), as continuações com outro título ou nova geração (Initial D × MF Ghost, Inuyasha × Yashahime, Touch × MIX, Ashita no Joe × Megalo Box, Tsubasa × xxxHOLiC, Mai-HiME × Mai-Otome, Mazinger × Grendizer…) e, pela regra das sagas, Yu-Gi-Oh!, Beyblade, Time Bokan, a série Yuusha e Eldran por série. Ficaram juntos os curtas e spin-offs da mesma obra (Shin-chan, Osomatsu, BanG Dream!, Haruhi, Kaiji/Tonegawa, Barakamon/Handa-kun) e os falsos positivos de grafia (Monogatari, To LOVE-Ru, K-ON!). Aplicado no PostgreSQL local depois de backup (`backups/favespace-local-before-small-franchise-review-20261208-204033.dump`): 151 animes em 60 franquias novas. A entrada do dono em Neverland (nota 7.5, completo, sem atividade por temporada) ficaria com NIGHT HEAD, que manteve o ID antigo; foi movida à mão para a franquia nova de Neverland, com a resenha e as notas da entrada, e um novo recálculo sincronizou as temporadas. Biblioteca com 100 entradas, nenhuma temporada fora da franquia da entrada e nova simulação sem mudanças. Pendências: a busca não pega uma junção em que só uma das obras tem série (por exemplo, uma série com filmes de outra obra); e, quando uma entrada sem atividade por temporada fica numa franquia dividida, o recálculo a deixa no lado que mantém o ID, que pode não ser o que a pessoa acompanhava.

**Entrada sem registro por temporada numa franquia dividida (08/12/2026):** resolvido. Sem nota, progresso, tier, status próprio ou resenha em nenhuma temporada, nada no banco diz qual obra a pessoa acompanhava (as temporadas da entrada de Neverland tinham todas a mesma data de criação, porque a franquia já era mista quando a entrada foi criada). A entrada passa a seguir a parte com o anime mais popular do catálogo, com nota, status e resenha da entrada, desde que a pessoa não tenha entrada lá; as temporadas da outra parte, sem registro, são apagadas. Teste em `FranchiseSplitsTest`. O banco local não muda: não há temporadas fora da franquia da entrada.

**Spin-offs e curtas (09/12/2026):** a aba "Temporadas e extras" juntava em "Temporadas" toda série de TV, TV curta ou web, e spin-offs como *NARUTO SD Rock Lee*, *Re:Zero Break Time* e *Chainsaw Biyori* apareciam entre as temporadas principais. A linha principal passou a ser a cadeia de `SEQUEL`, `PREQUEL` e `ALTERNATIVE` (que mantém FMA e Brotherhood juntos) a partir do anime principal; as séries fora dela vêm com `spin_off: true` em `GET /anime/franchises/{id}` e nas temporadas de `GET/POST/PATCH /anime/lists/{id}` (calculado na leitura, sem coluna nova), e o site as mostra num grupo "Spin-offs e curtas" logo depois das temporadas. Simulação no banco local: 682 séries em 412 franquias (Railgun em Index, SAO Alternative, Bakuen, Sword Oratoria, Vigilante, os minis). A mesma simulação mostrou franquias cujo principal era o mini lançado antes da série; por isso uma série curta (TV curta ou web) sem continuações, derivada (`PARENT`, `SIDE_STORY`, `SPIN_OFF`) de outra candidata do mesmo grupo, deixa de ser candidata. Com continuações a derivada é a série de verdade (Ponkotsu Quest, com oito temporadas, derivada de um curta de três episódios). Simulação: 9 franquias trocam de principal (Akuyaku Reijou Mini, Okashi na Tensei Mini, Ao no Orchestra 5-bu, Aa! Megami-sama! Chichaitte, Shanhe Jian Xin Xiao Juchang e quatro promocionais), nenhuma na biblioteca do dono, nenhum anime muda de franquia. Testes em `FranchiseRepresentativeTest` e `AnimeFranchiseShowTest`. Aplicado no PostgreSQL local depois de backup (`backups/favespace-local-before-spin-off-representatives-20261209-084930.dump`): 9 franquias trocaram de principal, biblioteca com 100 entradas e nova simulação sem mudanças. No site, uma ONA de um episódio vai para "OVAs e especiais", como na escolha do principal, mesmo quando está na linha principal (*MONSTERS: 103 Mercies Dragon Damnation*, marcado como anterior a One Piece no catálogo).

**Temporadas novas numa entrada concluída (09/12/2026):** concluir a franquia marcava como concluídas todas as temporadas, inclusive as anunciadas e as que entraram no catálogo depois (Frieren 3, Mugenjou-hen 2 e 3; Re:Zero 4 na data em que a pessoa concluiu a 3). Agora concluir só conclui o que já tinha estreado na data da conclusão (`Anime::releasedBy`: não `NOT_YET_RELEASED` e estreia até a data), no formulário, na sincronização das temporadas após o recálculo e na importação do ListaAnimes. As outras ficam sem status, e a pessoa pode marcá-las mesmo com a franquia concluída; concluir de novo, numa data posterior à estreia, as conclui. A entrada continua Concluída. Testes em `FranchiseListCrudTest` e `ListaAnimesImportTest`. Os dados já gravados não mudam com o código: a correção da biblioteca do dono é uma operação à parte.

**Temporada que ainda não estreou e aviso de estreia (09/12/2026):** ainda era possível dar nota, resenha, progresso e conclusão a uma temporada anunciada. Agora `PATCH /anime/lists/{id}/seasons/{season}` só aceita Planejo assistir (ou nenhum status) numa temporada que não estreou (`releasedBy(now())`); nota, progresso, data de conclusão, resenha e tier manual voltam 422, e o site troca o botão "Avaliar" pela previsão ("Estreia em 01/10/2027", "Estreia em outubro de 2027" ou "Estreia em 2027"). Para o aviso, a migration `2026_12_09_120000_add_premiere_notifications` cria `animes.start_date_precision` (day, month ou year: o AniList dá datas incompletas e o catálogo grava "2027" como 2027-01-01) e `notifications.anime_id`. O comando diário `anime:notify-premieres` (09h, `--days=7`, `--dry-run`) avisa quem tem a franquia na biblioteca, não desistiu dela e não marcou a temporada (ou só planeja ver), uma vez por pessoa e temporada, só para estreias com dia conhecido; enquanto a precisão não for importada, uma data no dia 1º é tratada como incerta. O aviso (`season_premiere`) não tem autor: `visibleTo` passou a aceitá-lo quando a entrada é de quem vê, e ele leva à entrada com a capa e a data. Testes em `SeasonPremiereTest` e `AniListClientTest`.

**Tiers da biblioteca importada (09/12/2026):** a importação do ListaAnimes gravava as notas sem chamar `TierService::sync`, então as entradas importadas ficavam fora de qualquer tier até serem editadas no site. Agora a importação calcula o tier automático da entrada e das temporadas com nota, sem mexer nas datas. Teste em `ListaAnimesImportTest`. No banco local, depois de backup (`backups/favespace-local-before-tiers-and-naruto-20261209-103859.dump`), os tiers do dono foram recalculados: 99 entradas com tier (a única sem é Naruto, ainda sem nota); na mesma operação, a conclusão de NARUTO passou para 23/11/2026 00:02, a data da resenha.

**Operação:** a migration no banco local ou da aplicação é uma operação à parte, com backup; até ela, `GET /notifications` falha, porque a visibilidade consulta `anime_id`. A precisão das datas chega com a próxima importação do catálogo.

### Decisões tomadas

1. Cortes num arquivo versionado, não em tabela com moderação (08/12/2026).
2. O filme *Boruto: Naruto the Movie* (2015) e seus especiais ficam em Boruto (08/12/2026).
3. Pokémon separa Ash, Horizontes e os spin-offs grandes (08/12/2026).

**Operação:** sem migration. O recálculo agendado aplica os cortes depois do deploy, então o primeiro recálculo no banco da aplicação deve ser feito à mão, com backup, depois de conferir o `--dry-run`. Integração por PR `backend`/`frontend` → `main` com merge commit, sincronizando as branches permanentes.

## Escala de tiers personalizável — plano de 09/12/2026

**Origem:** o dono quer que cada pessoa configure a própria tier list: mudar as notas de corte, ter mais tiers, dar nomes próprios e, em outro modo, escolher o tier sem precisar dar nota. A API já guarda uma escala por usuário e categoria (`franchise`, `anime`, `character`). `PUT /me/tier-settings/{category}` já aceita de 1 a 30 tiers, nome de até 50 caracteres e nota mínima, com `expected_revision` (conflito 409). Também já valida que as notas mínimas são distintas, decrescentes e incluem zero, e recusa com 422 a remoção de um tier que tenha itens fixados à mão. Cada entrada aceita `tier_mode` (`automatic`/`manual`) e `tier_id`. A web só lê a escala: a `TierListPage` mostra "nota ≥ X", não há tela para editar a escala nem onde fixar o tier de um item, e a cor do tier (`tierTone`) depende do nome S–F, então um nome próprio fica sem cor. Este registro autoriza só o planejamento. A web é na `frontend` e os ajustes de API na `backend`.

### Etapa 1 — Editor da escala (frontend; pequenos ajustes na backend)

**Objetivo:** a pessoa ajustar notas de corte e criar, renomear, reordenar e remover tiers em cada categoria.

- Tela de configuração da escala por categoria (Franquias, Temporadas, Personagens), acessível pela tier list e pelas configurações. Linhas com nome e nota mínima, adicionar, remover e reordenar. A última faixa fica fixa em 0 e as outras são decrescentes.
- Modelos prontos para começar: o padrão S–F, "5 tiers" (S/A/B/C/D) e "3 tiers" (Amei/Gostei/Não gostei), editáveis depois.
- Prévia antes de salvar: quantos itens automáticos mudam de tier. Se um tier removido tiver itens fixados à mão, a tela diz quais são e não deixa salvar até movê-los (a regra atual da API).
- Conflito 409: avisar que a escala mudou em outra aba e recarregar.
- Cores: trocar a cor por nome por cor por posição na escala (do primeiro ao último tier), para nomes próprios terem cor também na tier list, nos selos e na imagem de compartilhamento.
- API: mensagens de validação em português e, no 422 de tier com itens manuais, devolver os ids e títulos desses itens para a tela mostrar. Contrato no `openapi.json`.

**Aceite:** mudar a nota de corte reclassifica os itens automáticos e mantém os manuais; criar até 30 tiers com nomes próprios aparece na tier list, nos selos e no compartilhamento com cores coerentes; a remoção bloqueada explica quais itens mover.

**Testes:** Vitest da validação da escala e da cor por posição; Feature da API para as mensagens e a lista de itens no 422; e2e editando a escala e conferindo a tier list.

**Execução (09/12/2026):**
- API: `POST /me/tier-settings/{category}/preview` recebe o mesmo corpo do `PUT` e devolve `moved`, `changes` (tier antigo → novo, com a contagem; renomear um tier não conta como mudança) e `blocked` (itens fixados à mão num tier removido, com título, até 50). A prévia aplica a escala dentro de uma transação e a desfaz. O `PUT` continua recusando com 422 enquanto houver itens bloqueados; a lista fica na prévia, e não no erro.
- Mensagens da escala em português (validação, notas fora de ordem, tier de outra escala, conflito 409). Nomes repetidos são comparados sem diferenciar maiúsculas.
- Bug corrigido: quando a escala misturava tiers existentes e novos, o validador do Laravel devolvia os itens fora de ordem e a API recusava uma escala válida. O serviço volta a ordenar pelos índices.
- Web: página `/tiers/escala` (botão "Editar escala" na tier list), com abas Animes, Temporadas e Personagens; modelos "Padrão (S a F)", "5 tiers" e "3 tiers", que reaproveitam os tiers atuais pela posição; adicionar, remover, subir e descer (as notas ficam na posição, o tier muda de lugar); validação na tela; "Salvar escala" só com a prévia do que está na tela.
- Cor pela posição na escala (`tierTone(rank)`): a padrão S…F mantém as cores; do sétimo tier em diante, cinza. A tier list, os selos e a imagem de compartilhamento usam essa cor. Nomes longos diminuem na tier list e quebram em linhas na imagem.
- Validação: suíte da API em SQLite (414 aprovados, 61 pulados) e PostgreSQL (474 aprovados, 1 pulado), com 3 testes novos em `PersonalTierTest`; Vitest (91, com `tiers.test.ts` e o nome do tier na imagem), typecheck e lint. No navegador local, com a conta de teste: modelo de 3 tiers, nome longo, prévia, salvar, tier list com cores e nome quebrado, erro de nota fora de ordem e layout no celular; a escala da conta voltou ao padrão depois. O Playwright novo ("escala de tiers: trocar por três tiers…") fica para o CI.
- Cor escolhida (decisão pendente 2, decidida em 09/12/2026): migration aditiva `2026_12_09_200000_add_color_to_personal_tiers` (`personal_tiers.color`, nula). Paleta fixa de 10 cores (`TierService::COLORS`: red, orange, yellow, lime, green, teal, blue, purple, pink, gray); cor fora dela volta 422 em português. O `PUT` recebe a lista completa, então omitir a cor de um tier a limpa. Sem cor, a web usa a da posição. No editor, o número de cada tier abre a paleta, com "Automática (…)" e as 10 cores; a cor acompanha o tier ao subir ou descer, e os modelos voltam às cores automáticas. Tier list, selos e imagem de compartilhamento usam a cor escolhida. Migration aplicada no PostgreSQL local depois de backup (`backups/favespace-local-before-tier-colors-20261209-234140.dump`). Validação: suíte da API em SQLite (415 aprovados, 62 pulados) e PostgreSQL (476 aprovados, 1 pulado); Vitest (91); no navegador, escolher rosa, salvar e ver na tier list, e voltar à automática.
- Tier list editável (10/12/2026), no estilo do TierMaker, a pedido do dono. Substitui a página `/tiers/escala`, que foi removida, e a rota de prévia, também removida:
  - A própria `/tiers` é o editor. Faixas com a cor do tier; arrastar um item muda o tier (fixando-o) e a ordem, com o mouse ou segurando o dedo; o botão "…" do item faz o mesmo sem arrastar e devolve ao tier da nota. Itens sem nota ficam em "Sem tier". Nova aba Temporadas, sem link público.
  - Clicar no nome de um tier (ou no lápis) abre nome, nota mínima e cor, com tier novo acima ou abaixo e remover; setas mudam a ordem; os três modelos continuam. Cada mudança é salva na hora.
  - API: `PATCH .../items/{id}/position` aceita `tier_id` (muda de faixa, fixando) ou `tier_mode: automatic` (volta ao tier da nota); `PUT` aceita `release_pinned`, que devolve ao automático os itens fixados num tier removido. Sem ele, a recusa com 422 continua.
  - Validação: API em SQLite (416 aprovados, 63 pulados) e PostgreSQL (478 aprovados, 1 pulado); Vitest (92), typecheck e lint. No navegador local, com a conta de teste: arrastar entre faixas com o mouse, criar, editar e remover tier, voltar à nota e reordenar; no celular, o arraste por toque foi simulado por eventos. A conta de teste voltou ao estado anterior. O Playwright ("tier list: editar um tier e arrastar um item") fica para o CI.
- Modelos salvos (10/12/2026): tabela `tier_templates` (migration aditiva `2026_12_10_120000`, aplicada no PostgreSQL local depois de backup), `GET`/`POST /me/tier-templates` e `DELETE /me/tier-templates/{id}`. Guardam só os tiers, até 20 por pessoa; nome repetido substitui. Na tier list, o botão "Modelos" abre a janela com os salvos, os prontos e o campo para salvar.
- Copiar modelo (11/12/2026): `GET /users/{user}/tier-settings/{category}` devolve os tiers de um perfil visível, sem ids; na tier list de outra pessoa, "Copiar modelo" salva nos modelos de quem copia.
- A parte de arrastar na tier list da etapa 2 está feita; resta o seletor de tier nas páginas da entrada, da temporada e do personagem, com o selo "fixado".

### Etapa 2 — Fixar o tier de um item (frontend; depende da 1)

**Objetivo:** escolher o tier de um item à mão, independentemente da nota, e voltar ao automático.

- Na página da entrada, da temporada e do personagem: seletor de tier com "Automático (pela nota)" e os tiers da escala. Na tier list do dono, arrastar o item para outra faixa fixa o tier (o arraste dentro da faixa já usa `PATCH .../position`).
- Selo discreto "fixado" nos itens manuais, com a ação "voltar ao automático".

**Aceite:** um item com nota 9 pode ficar no tier C; o selo aparece; voltar ao automático devolve o tier da nota.

**Testes:** Vitest do seletor; e2e fixando e desfazendo.

### Etapa 3 — Modo "só tier" (backend e frontend; depende da 2)

**Objetivo:** a pessoa usar a tier list sem notas, só escolhendo o tier.

- Coluna `tier_settings.mode` (`score` por padrão, ou `tier_only`), em migration aditiva. No modo `tier_only`, a nota mínima deixa de ser exigida e de ser mostrada, e itens novos entram como "sem tier" até a pessoa escolher. A nota continua opcional em cada entrada e não muda o tier.
- Trocar de modo: de `score` para `tier_only`, os tiers atuais viram manuais (nada muda de lugar). De `tier_only` para `score`, perguntar se os itens fixados continuam fixados ou voltam ao automático.
- Contrato, Resources e textos da tier list ("nota ≥ X" some nesse modo).

**Aceite:** no modo "só tier", a pessoa monta a lista inteira sem dar nenhuma nota; trocar de modo não perde nenhuma posição sem a pessoa decidir.

**Testes:** Feature (migração do modo, troca nos dois sentidos, entrada nova sem tier); SQLite e PostgreSQL; e2e no modo "só tier".

### Princípios propostos (a confirmar)

1. A escala continua por pessoa e por categoria; o tier não é usado para comparar pessoas (compatibilidade, ranking e retrospectiva continuam pela nota).
2. Não se inventa nota a partir do tier.

### Decisões pendentes

1. Ao remover um tier com itens fixados, além de bloquear (hoje), oferecer mover os itens para outro tier na mesma operação?
2. ~~Cor escolhida pela pessoa por tier (coluna nova) ou só a cor por posição?~~ Decidido em 09/12/2026: cor escolhida, de uma paleta fixa, com a da posição quando não houver.
3. Na troca de `tier_only` para `score`, o padrão é manter os itens fixados ou voltar ao automático?
4. Recursos que hoje usam a nota (estatísticas, retrospectiva) devem considerar o tier de quem usa o modo "só tier"?

**Operação:** a migration da etapa 3 no banco local ou da aplicação é uma operação à parte, com backup. Integração por PR `backend` → `main` antes de `frontend` → `main`, com merge commit, sincronizando as branches permanentes.

## Velocidade e teste de carga — 11/12/2026

**Origem:** etapa 2 do plano de lançamento. Telas lentas na cópia local (personagens 2–5 s, filtros de franquias 3–8 s, página funda de personagens mais de 2 min) e nenhuma medida de quantas pessoas o servidor aguenta.

**Execução (11/12/2026):**
- Causa principal: chaves estrangeiras sem índice (o PostgreSQL não cria sozinho). Migration aditiva `2026_12_11_120000_add_foreign_key_indexes` com os índices `fk_*` das tabelas de vínculo, biblioteca, resenhas e relações.
- `2026_12_11_120100_add_character_listing_columns`: coluna `characters.adult_only` (personagem só de animes vedados), atualizada ao importar anime ou personagem e ao reconstruir franquias; índice de listagem `(source, adult_only, name, id)`; extensão `pg_trgm` com índices de busca em nome, nome em japonês e apelidos (só PostgreSQL).
- `/character`: pagina pelos IDs com a marca gravada e completa só os 25 da página, que continuam conferidos um a um contra conteúdo adulto. A conferência passou a olhar só os personagens em questão (antes calculava todos os escondidos, 0,45 s por pedido, inclusive no middleware das páginas de personagem).
- Opções de filtro em cache por 1 h, limpo ao importar ou reconstruir (`FilterOptions::forget`).
- `/anime/franchises`: o resumo só entra na consulta quando um filtro ou ordem o usa; gêneros, tags e estúdios dos cards vêm em três consultas para a página toda.
- Busca de texto por `IN (… UNION …)` em vez de `OR` com subconsultas; animes hentai por `NOT IN` de uma lista fixa.
- `jit = off` na conexão PostgreSQL: o JIT somava segundos às consultas grandes sem ganho.
- Notificações: sem notificação nenhuma, a lista e o contador respondem sem a consulta de visibilidade.
- Franquias relacionadas: filtro pelos membros, para usar os índices de `anime_relations`.
- `view=tier` em `GET /anime/lists`, `/anime/lists/seasons` e nas versões públicas: só tier, nota e capa, 100 por página. A tier list da web usa esse formato (de 525 KB para cerca de 10 KB por página).
- `2026_12_11_120200_add_franchise_listing_column`: coluna `franchises.listed` (tem anime e nenhum adulto ou hentai), atualizada quando um anime muda de franquia ou de classificação, ao importar e ao reconstruir; índice na ordem padrão `(source, listed, title IS NULL, title, id)`; índices `pg_trgm` nos títulos de franquias e animes. A lista e a contagem leem a marca; os itens da página continuam conferidos ao vivo. Página de franquias: 77 ms → 10 ms por consulta; busca por título: 50 ms → 8 ms.
- Redis na homologação em Docker (`redis:8.2-alpine`, só na rede interna, sem disco, 256 MB) para cache, locks e o limitador de pedidos; extensão `phpredis` 6.3.0 na imagem da API. Sessões continuam no banco, porque "sair de todos os aparelhos" apaga as linhas da tabela; a fila também, por entrar no backup.
- gzip no Nginx da API (JSON) e da web (CSS, JS, JSON, SVG). A web confere conquistas no máximo uma vez por minuto (antes, a cada 10 s de navegação).

**Medição (mesma cópia isolada, PostgreSQL 17 em Docker, um pedido por vez):** personagens 3,8 s → 0,15 s; personagens página 300 mais de 2 min → 0,2 s; filtros de franquias 3–8 s → 0,2 s (em cache); contador de notificações 0,3 s → 0,02 s; franquias por temporadas 3,3 s → 0,46 s; tier list 525 KB → 10 KB por página. As 55 respostas medidas são idênticas às de antes.

**Teste de carga (k6, pilha de homologação em Docker com 4 CPUs para banco, PHP e o próprio k6; 300 contas de teste com cópia da biblioteca; pausas de 2–5 s; leitura, busca, biblioteca, tier list e nota):**

| Pessoas ao mesmo tempo | Antes | Depois, cache no banco | Depois, cache no Redis |
| --- | --- | --- | --- |
| 50 | 35 s, 24% de falhas | 3,6 s (p95 6,2 s), sem falhas | 3,4 s (p95 5,6 s), sem falhas |
| 200 | 58 s, 100% de falhas | 19 s (p95 25 s), sem falhas | 15 s (p95 19 s), sem falhas |
| 500 | 57 s, 100% de falhas | 41 s, 5% de falhas | 35 s (p95 49 s), sem falhas |

Tempo médio por resposta. Com o Redis, a vazão sob carga subiu cerca de 27%.

**Limite desta máquina (Redis, 60 s por nível):** 5 pessoas: mediana 0,17 s, p95 0,60 s; 10: 0,20 s e 0,77 s; 20: 0,47 s e 1,9 s; 30: 2,1 s e 4,9 s. Cerca de 9 pedidos por segundo antes da fila crescer, o que equivale a 10–20 pessoas clicando sem parar. Banco e PHP dividem a CPU por igual (cerca de 0,3 s de CPU por pedido somados).

A meta de 95% em até 300 ms não foi atingida: mesmo sem carga, biblioteca (0,4–0,7 s, 21 consultas com resenhas e temporadas das 25 entradas), entrada da biblioteca e salvar nota passam de 300 ms. As outras telas comuns ficam abaixo.

**Teste na VM de homologação (11/12/2026):** 2 vCPUs e 8 GB; pilha separada (`~/favespace-perf`, rede própria) com cópia do banco de homologação e 300 contas sintéticas de 100 franquias populares; k6 em contêiner na própria VM; a homologação ficou no ar. Mediana / p95, sem nenhuma falha em todos os níveis:

| Pessoas | Main `5bfabf2` | Biblioteca mais leve |
| --- | --- | --- |
| 5 | 0,10 s / 0,48 s | 0,09 s / 0,37 s |
| 10 | 0,11 s / 0,72 s | 0,10 s / 0,40 s |
| 20 | 0,27 s / 1,5 s | 0,12 s / 0,61 s |
| 30 | 0,69 s / 2,2 s | 0,29 s / 1,3 s |
| 50 | 2,5 s / 3,9 s | 1,4 s / 3,0 s |
| 200 | 13,6 s / 17,7 s | 10,5 s / 13,1 s |
| 500 | 37,8 s / 46,9 s | 23 s / 35 s |

Vazão máxima: de cerca de 12 para 16–18 pedidos por segundo. O banco usa um núcleo inteiro e o PHP quase outro.

**Biblioteca mais leve (11/12/2026):**
- `view=card` em `GET /anime/lists` e `/anime/users/{user}/lists`: tier, status, capa, temporadas sem detalhes e a resenha atual sem contadores de curtidas, comentários e salvamentos; 25 por página. A biblioteca, a home e o perfil usam esse formato (0,44–0,5 s → 0,14–0,2 s). A grade do catálogo e o download da tier list passam a usar `view=tier`.
- Resenhas atuais (`CurrentReviews`): só são consultadas para entradas e temporadas cuja publicação aponta para uma resenha atual; as outras recebem a lista vazia, o mesmo resultado sem a consulta, que custava cerca de 50 ms só de planejamento. Vale para a lista completa, a página da entrada, as temporadas e as respostas de salvar.
- Salvar nota numa franquia concluída conferia as temporadas de todas as pessoas com a franquia, uma consulta por pessoa (301 com 300 contas). Agora uma consulta acha só as entradas a que falta alguma temporada: de 2 s e 347 consultas para 0,24–0,36 s e 45.
- As 55 respostas de referência e 10 de entradas, temporadas e biblioteca pública são idênticas às de antes.

**Pendências:** página da entrada (0,2–0,45 s, com resenhas e históricos) e feed, que concentram a cauda do p95; feed (refeito na etapa 4, com cursor); repetir a carga no servidor de publicação (etapa 9), com CPU própria para o banco. Migrations no PostgreSQL local só com backup e autorização.

## Plano B do catálogo: MyAnimeList e TMDB + Wikidata — plano de 11/12/2026

Objetivo: deixar duas fontes alternativas ao AniList prontas para comparar e escolher depois, sem trocar a fonte em uso. A troca de verdade continua dependendo de um segundo "sim", com backup e serviços parados.

### Etapa 1 — Fonte MyAnimeList, API oficial (backend)
- `MyAnimeListClient` completo (`ANIME_PROVIDER=mal`), com `MAL_CLIENT_ID` e o limitador de pedidos.
- Normaliza para o vocabulário que o resto do código usa (formatos `TV`, `MOVIE`…, situação `FINISHED`…, relações `SEQUEL`…).
- Sem personagens: a API oficial não os oferece.
- Aceite: `anime:import` e `anime:import-relations` funcionam com `mal`; testes com respostas simuladas.

### Etapa 2 — Fonte TMDB + Wikidata (backend e frontend)
- `TmdbClient` (`ANIME_PROVIDER=tmdb`, `TMDB_TOKEN`): cada temporada de série e cada filme vira um anime. O ID externo junta tipo e número: filme `id×10+1`; temporada `série×1000 + temporada×10 + 2`.
- Título e sinopse em português quando o TMDB tem; capa e fundo de `image.tmdb.org`.
- Relações: temporadas em sequência; especiais (temporada 0) como história paralela; filmes ligados à série pela coleção do TMDB ou pelo Wikidata.
- `WikidataClient`: liga IDs do AniList e do MyAnimeList aos do TMDB.
- Renovação dos dados a cada 5 meses (o limite do TMDB é 6). Crédito do TMDB no rodapé quando a fonte for `tmdb`.
- Aceite: importação e relações com `tmdb`; testes com respostas simuladas.

### Etapa 3 — Pareamento com o catálogo atual (backend)
- Tabela `catalog_matches` (anime atual → ID na fonte nova, método e confiança).
- `catalog:match {mal|tmdb}`: pareia automaticamente (MyAnimeList pelo `mal_id`; TMDB pelo Wikidata e pela data de estreia da temporada), relata a cobertura (bibliotecas primeiro) e exporta e importa CSV para o pareamento manual.
- Aceite: relatório de cobertura das 100 franquias e do catálogo; CSV de ida e volta testado.

### Etapa 4 — Troca ensaiada (backend)
- `catalog:fetch {fonte}`: baixa os dados dos pareados para uma área de preparo, aos poucos e retomável.
- `catalog:switch {fonte}`: só simula por padrão. Com `--apply`, numa transação, reescreve cada anime pareado mantendo o ID interno, troca as relações, refaz as franquias (que mantêm os IDs) e deixa os personagens sem foto.
- Aceite: ensaio na cópia do banco com as mesmas contagens de bibliotecas, notas, tiers e resenhas antes e depois, e as 100 entradas do usuário intactas.

### Situação em 11/12/2026
- Etapas 1 a 4 escritas e testadas com respostas simuladas (14 testes em `tests/Feature/Catalog`).
- Ensaio do pareamento com o MyAnimeList na cópia local: 100 de 100 franquias em bibliotecas; 541 de 557 temporadas ligadas a bibliotecas; 20.962 de 22.609 animes no catálogo; 27 duplicados (dois animes do AniList no mesmo item).
- Ensaio com as chaves, só nos animes ligados a bibliotecas (cópia local com 300 contas de teste):
  - MyAnimeList: 570 animes baixados sem bloqueio (30 pedidos por minuto). Simulação: entradas de franquia, notas, resenhas e as 603 temporadas com registro próprio iguais antes e depois; somem só temporadas vazias, que o recálculo refaz.
  - TMDB: 294 de 557 temporadas pareadas (136 pelo Wikidata, 139 pela busca por título com a mesma estreia, marcadas "Conferir"; 25 conferidas, todas certas). As 100 franquias têm alguma temporada com par. 257 de 291 itens com sinopse em português. Simulação com os mesmos totais antes e depois.
  - Corrigido no ensaio: séries que o TMDB separa (Naruto e Naruto Shippuden) ligadas pelo Wikidata, e relação para uma temporada sem par levada à temporada pareada mais próxima da mesma série. A simulação agora lista as franquias que se dividiriam.
- Falta: baixar o catálogo inteiro (MyAnimeList ~11 h a 30 pedidos por minuto) e revisar os pares "Conferir" e os sem par do TMDB pelo CSV.
- Fluxo: `catalog:match {fonte}` → `--export`/`--import` para os pares manuais → `catalog:fetch {fonte}` até "Faltam: 0" → `catalog:switch {fonte}` (simula) → com backup e serviços parados, `--apply` → `ANIME_PROVIDER={fonte}`.

### Decisões pendentes
- Chaves: você cria o Client ID do MyAnimeList e o token do TMDB e os põe no `.env` local; sem elas, só os testes simulados rodam.
- MyAnimeList: as capas podem ser usadas? As traduções das sinopses exigem autorização deles.
- Os dados do AniList que sobrarem depois de uma troca (personagens, textos, animes sem par fora das bibliotecas): apagar ou manter até a resposta do AniList.
- Logo do TMDB: baixar o arquivo oficial deles para o rodapé.

## Primeiro acesso, Explorar e card de pessoas — plano de 14/12/2026

Objetivo: uma conta nova chega a um Explorar personalizado em menos de um minuto, sem vazar conteúdo privado.

### Etapa 1 — Primeiro acesso (backend e frontend)
- Arquivos: migration (`users.onboarded_at`, contas existentes já marcadas), `OnboardingController`, janela `OnboardingDialog` sobre o site.
- `GET /me/onboarding/picks`: populares de gêneros variados. `POST /me/onboarding`: até 20 animes, com nota opcional, pelo `FranchiseListService` e com a privacidade padrão da pessoa; `complete` grava `onboarded_at`.
- Funciona antes de confirmar o e-mail (só enquanto o primeiro acesso não terminou); depois disso vale a regra de sempre.
- Aceite: conta nova vê a janela com o fundo escurecido (Esc e clique fora não fecham); pular ou concluir não volta a mostrar; "Ajustar meus gostos" reabre a janela.

### Etapa 2 — Explorar personalizado (backend e frontend)
- Arquivos: `Recommendations`, `DiscoverController`, tabela `discover_dismissals`, seções na `ExplorePage`.
- `GET /me/discover`: Para você, Em alta, Da temporada e Porque você gostou de…, cada item com o motivo. `PUT`/`DELETE /me/discover/dismissals/{franchise}` para "Não tenho interesse".
- Pontos: gêneros e estúdios das notas altas, pessoas seguidas (só entradas visíveis ao leitor), popularidade e atividade dos últimos 30 dias; no máximo 3 itens por gênero principal em cada seção.
- Fora: adulto e hentai, o que a pessoa já tem, dispensados, contas bloqueadas ou suspensas.
- Sem busca, o Explorar mostra só destaques (seções personalizadas, personagens mais favoritados, sugestões de pessoas); o catálogo paginado aparece apenas como resultado de busca.

### Etapa 3 — Card de pessoas (backend e frontend)
- Sugestões trazem compatibilidade (porcentagem e animes em comum) e até 3 capas das entradas mais bem avaliadas que o leitor pode ver.
- `SuggestedPeople` em lista (linhas de `UserRow`), com as capas à direita; no celular, sem as capas. Perfil privado mostra só o básico.

Testes: privacidade das recomendações e do card, exclusões, primeiro acesso sem e-mail confirmado, contrato OpenAPI.

### Situação em 14/12/2026
- Feito: as três etapas, com testes de privacidade (o que o leitor não vê não conta nas recomendações nem nos cards), exclusões e primeiro acesso sem e-mail confirmado.
- Na cópia local com o catálogo real: Explorar em 260–390 ms com as listas de todos (populares, temporada, em alta) guardadas por 10 minutos; a primeira montagem leva cerca de 500 ms.
- A janela de primeiro acesso só abre quando a API manda `onboarded_at: null`.
- Migration aplicada no banco local em 14/12/2026, com backup antes e as mesmas contagens depois.
- A lista de busca de pessoas (`PeopleList`) continua sem compatibilidade e capas: a busca da API não manda esses dados.

## Ajustes da tier list — plano de 14/12/2026

Objetivo: baixar a tier list como imagem pela própria página, ordem padrão por nota dentro de cada tier e mais liberdade de cores. Vem antes do feed.

### Etapa 1 — Baixar imagem (frontend)
- Arquivos: `TierListPage.vue`, `useTierDownload.ts`, `lib/tierExport.ts`.
- "Baixar imagem" dentro da janela de compartilhar da página Tier List, em todas as abas (hoje só existe em Minha Lista, só para animes). Temporadas, sem link público, abrem a janela só com a prévia e o baixar.
- A imagem segue a ordem e as cores da tela, inclusive cores personalizadas.
- Aceite: a imagem baixada mostra os mesmos tiers, itens e ordem da tela nas duas categorias.

### Etapa 2 — Ordem por nota dentro do tier (backend e frontend)
- Arquivos: migration (`personal_tiers.custom_order`, padrão falso), `TierService` (ordenação e reposicionamento), `TierListPage.vue`, contrato OpenAPI.
- Padrão: maior nota primeiro; com nota igual, o que entrou antes na biblioteca.
- Arrastar um item dentro do tier liga a ordem própria daquele tier e grava a posição de todos os itens dele.
- Item novo num tier com ordem própria entra no fim.
- Botão "Ordenar por nota" no tier volta ao padrão (desliga a ordem própria).
- Aceite: dois animes no mesmo tier aparecem pela nota; depois de arrastar, a ordem escolhida fica; "Ordenar por nota" desfaz.

### Etapa 3 — Cores (backend e frontend)
- Arquivos: `TierService::COLORS` e validação, `lib/format.ts` (`TIER_PALETTE`, `tierColor`), `EditTierDialog.vue`, `TierBadge.vue`, `lib/tierExport.ts`, contrato OpenAPI.
- Cor nova "Fúcsia", entre o roxo e o rosa.
- Cor personalizada: seletor de cor na edição do tier; a API aceita `#rrggbb` além das cores da lista (a coluna já comporta).
- O texto sobre a faixa usa preto ou branco conforme o contraste da cor escolhida.
- Aceite: tier fúcsia e tier com cor personalizada aparecem iguais na tela, no compartilhamento e na imagem baixada.

Testes: ordenação padrão e ordem própria (API), validação de cor, `tierExport` com cor personalizada (Vitest) e o teste de ponta a ponta da tier list.

### Decisões tomadas
- Item novo num tier com ordem própria entra no fim.
- A cor nova se chama "Fúcsia".

### Situação em 14/12/2026
- Feito: as três etapas. Rota nova `DELETE /me/tier-settings/{category}/tiers/{tier}/custom-order`; `custom_order` vem em cada tier.
- A migration põe todos os tiers existentes na ordem por nota; ordens arrumadas à mão antes dela não são guardadas.
- Testado na cópia local em PostgreSQL: ordem por nota, arrastar, recarregar, "Ordenar por nota", fúcsia, cor própria e a imagem gerada.
- Falta: aplicar a migration no banco da aplicação (com backup e o seu sim).

## Feed — plano de 14/12/2026

Objetivo: um feed com as abas **Para você** (padrão) e **Seguindo**, em que só sobe o que importa (resenha, nota, conclusão, desafio), sem repetir ao rolar e sem vazar conteúdo privado. Medida de sucesso: animes salvos, seguidores novos e conversas, não tempo de tela.

### Como é hoje
- `FeedController@index` junta, só de quem a pessoa segue: entradas de anime por `franchise_lists.updated_at`, resenhas de temporada e de personagem por `review_updated_at` e desafios por `updated_at`. Paginação por página (25), com `PaginationBar`.
- Problema principal: qualquer edição numa entrada (progresso, notas, privacidade) muda `updated_at` e leva a entrada antiga ao topo.
- Não há "Para você", agrupamento nem limite por pessoa. Inserções no meio da leitura fazem itens se repetirem entre páginas.

### Etapa 1 — Eventos do feed (backend)
- Arquivos: migration `feed_events` (`user_id`, `kind`, `subject_type` + `subject_id`, `franchise_id`/`character_id`, `score`, `occurred_at`, índices por `occurred_at, id` e por `user_id, occurred_at`), model `FeedEvent`, serviço `FeedEvents` chamado de onde a ação acontece (`FranchiseListService`, temporadas, personagens, publicação de resenha, desafios).
- Tipos: `reviewed` (resenha nova ou versão nova publicada), `scored` (primeira nota ou mudança de pelo menos 1 ponto), `completed` (status passou a concluído), `challenge` (entrada de desafio criada).
- Não geram evento: progresso, notas pessoais, privacidade, tier, favoritos, edições pequenas.
- A visibilidade não fica gravada no evento: ela é conferida na leitura, pelo item de origem (`visibleTo`). Tornar algo privado tira do feed na hora; apagar a entrada apaga os eventos.
- Migration de preenchimento a partir do que existe: `completed_at`, datas de publicação das resenhas, histórico de notas (`franchise_list_scores`, notas de temporada) e desafios.
- Aceite: editar o progresso ou a privacidade de uma entrada antiga não cria evento; dar a primeira nota, concluir ou publicar resenha cria.

### Etapa 2 — Aba Seguindo (backend)
- Arquivos: `FeedController`, `FeedItemResource`, contrato OpenAPI.
- `GET /feed?tab=following&cursor=…`: eventos de quem a pessoa segue, por `occurred_at` decrescente, com cursor (`occurred_at`, `id`) em vez de página, 20 cartões por vez.
- Agrupamento: eventos do mesmo item juntam num cartão (nota + conclusão + resenha do mesmo anime viram um); eventos seguidos da mesma pessoa em até 6 horas viram um cartão de grupo ("Fulano avaliou 5 animes"), com até 4 capas.
- No máximo 3 cartões seguidos da mesma pessoa; o resto dela desce.
- Compatibilidade: `GET /feed?page=` continua respondendo como hoje até a web nova entrar, e sai num PR seguinte.
- Aceite: rolar até o fim não repete cartão, mesmo com eventos novos chegando no meio; cartões respeitam privacidade, bloqueios (nos dois sentidos), contas suspensas e conteúdo adulto.

### Etapa 3 — Aba Para você (backend)
- Arquivos: serviço `FeedRanking`, `FeedController`, contrato OpenAPI.
- Candidatos (últimos 30 dias): eventos de quem a pessoa segue e resenhas **públicas** de quem ela não segue (perfil público, entrada pública, sem bloqueio, sem suspensão, sem adulto).
- Pontuação: proximidade (segue, segue de volta, amigos próximos), gosto em comum (`TasteCompatibility`), reações da resenha (curtidas e comentários, em escala logarítmica) e tempo (meia-vida de 48 horas). Com poucos usuários, as resenhas bem avaliadas da comunidade pesam mais.
- Variedade: no máximo 2 cartões por pessoa e 1 por anime a cada 20.
- Sem repetição ao rolar: a primeira página monta uma lista ordenada de até 200 cartões e guarda por 15 minutos; o cursor aponta a posição nessa lista. A visibilidade é conferida de novo ao montar cada página.
- Cada cartão traz o motivo ("Você segue", "Gosto parecido com o seu", "Em alta na comunidade").
- Aceite: conta nova, sem seguir ninguém, vê resenhas públicas da comunidade; nada privado aparece; o feed responde em até 300 ms na cópia local com o catálogo real.

### Etapa 4 — Tela do feed (frontend)
- Arquivos: `FeedPage.vue`, `FeedCard.vue`, cartão de grupo novo, `feedApi`, tipos.
- Abas Para você e Seguindo (na URL), rolagem contínua (`IntersectionObserver`) com o botão "Carregar mais" como alternativa e para teclado/leitor de tela.
- Cartão de grupo com capas e "ver tudo"; motivo do cartão em texto discreto.
- Telas vazias: sem seguir ninguém, a aba Seguindo sugere pessoas (`SuggestedPeople`); Para você nunca fica vazia enquanto houver resenha pública.
- Aceite: as duas abas no computador e no celular, temas claro e escuro; voltar para o feed mantém a aba.

### Testes
- API: geração de eventos (o que cria e o que não cria), preenchimento pela migration, privacidade (privado, seguidores, amigos próximos, bloqueio nos dois sentidos, suspensão, adulto, perfil privado), cursor sem repetição, agrupamento, limite por pessoa, ranking e variedade, em SQLite e PostgreSQL.
- Web: Vitest dos cartões e da rolagem; Playwright com as duas abas e o carregar mais.
- Desempenho: medição na cópia local antes e depois.

### Decisões (14/12/2026)
- Agrupamento: atualizações seguidas da mesma pessoa em até 6 horas viram um cartão de grupo.
- Nota: só a primeira nota e mudanças de 1 ponto ou mais geram evento.
- Para você, de quem a pessoa não segue: só resenhas públicas (sem notas e conclusões).
- A própria atividade não aparece no feed da pessoa.
- Medir o sucesso (animes salvos, seguidores e conversas vindos do feed) fica para depois da publicação.

### Situação em 14/12/2026
- Etapa 1 feita, sem commit: tabela `feed_events` (migration `2026_12_16_100000_create_feed_events`, com preenchimento pelo histórico), model `FeedEvent` e `App\Services\FeedEvents`, registrado no `AppServiceProvider` pelos eventos dos modelos.
- Regras extras decididas na implementação: uma versão nova da resenha só sobe 24 horas depois da anterior que subiu (corrigir o texto logo depois não sobe de novo); a nota compara com a última que subiu, não com a anterior, para vários meios pontos somarem; a conclusão das temporadas feita junto com a da franquia não gera evento por temporada.
- A saída do desafio passou a apagar a entrada uma a uma, para o evento sair junto.
- Testes: `tests/Feature/Feed/FeedEventsTest.php` (o que gera e o que não gera, temporadas, personagens, desafios, preenchimento). Suíte completa em SQLite passando; migration ensaiada na cópia de teste em PostgreSQL (30 mil entradas em 6 s). Não aplicada no banco local.
- Etapa 2 feita, sem commit: `GET /feed?tab=following&cursor=…` em `App\Services\FeedCards` (20 cartões por página, cursor pelo último evento usado, grupos de 6 horas, item por entrada, desafio em cartão próprio, até 3 cartões seguidos por pessoa). Sem `tab`, o formato antigo continua igual (agora carregando as entradas pelo mesmo `FeedCards::loadEntries`).
- Desempenho na cópia de teste (30 mil entradas): 150–350 ms por página, contra cerca de 380 ms do feed antigo; a privacidade é conferida só nos eventos lidos, em lotes de 200 (até 4 por página). O que mais pesa agora é carregar as entradas e resenhas dos cartões, igual ao feed antigo.
- Detalhe: um grupo pode se dividir entre duas páginas quando cai no limite dos 20 cartões; nenhum evento se repete. Testes em `tests/Feature/Feed/FeedFollowingTest.php`; contrato atualizado.
- Etapa 3 feita, sem commit: `GET /feed?tab=for_you` em `App\Services\FeedRanking` (pontos, variedade, lista guardada 15 minutos no cache, motivo do cartão) e `TasteCompatibility::percents` (só a porcentagem, para várias pessoas). Cursor vencido ou inválido responde 422 pedindo para recarregar.
- Detalhe: "amigos próximos" exige que o amigo siga a pessoa, então quem o leitor não segue só aparece com resenha pública; o cartão de grupo de quem o leitor não segue também segue as regras de 6 horas. Testes em `tests/Feature/Feed/FeedForYouTest.php`.
- Desempenho na cópia de teste, depois de contar os comentários sem conferir a resenha de novo (`ReviewComment::visibleOnShownReview`, usado em `withInteractionCounts`, que vale para todas as telas de resenha): "Para você" 230–330 ms na primeira página, Seguindo 110–230 ms, feed antigo de cerca de 380 para 230 ms.
- Etapa 4 feita, sem commit (web): `FeedPage.vue` com as abas Para você (padrão) e Seguindo (`?aba=seguindo`), rolagem contínua por `IntersectionObserver` e botão "Carregar mais"; `FeedGroupCard.vue` (até 4 capas, "Ver tudo" abre a lista); `FeedCard.vue` mostra o que aconteceu ("concluiu e avaliou"), a data do evento e o motivo; `lib/feed.ts` com os textos. Cursor vencido em "Para você" recarrega do topo com aviso. Telas vazias sugerem pessoas.
- Verificação: typecheck, lint, Prettier, 112 testes unitários e 6 de ponta a ponta (novo: feed com as duas abas); no navegador, com a cópia de teste, as duas abas no computador e no celular, temas claro e escuro, "Ver tudo" e a rolagem até o fim (95 cartões, sem erros).
- Falta para usar no site local: aplicar a migration `2026_12_16_100000_create_feed_events` no banco local (com backup). Sem ela, as abas novas respondem com erro. O formato antigo do `/feed` (por página) sai num PR seguinte, depois que a web nova estiver na main.
- Tela da resenha (pedido de 14/12/2026, junto da etapa 4): `GET /reviews/{kind}/{id}` passa a trazer `entry` (o anime, a temporada ou o personagem no formato do feed, só na versão atual) e `username`/`avatar` da autora. Na web, `/resenha/anime|temporada|personagem/:id` mostra o texto inteiro e os comentários abertos; no feed, clicar no texto ou no ícone de comentário abre essa tela, e voltar mantém os cartões e a rolagem (lembrança de 10 minutos). Sem acesso: "Resenha indisponível", sem revelar se existe. Testes: `ReviewPageTest` (3), unitários e o teste de ponta a ponta do feed.
- Marcações em comentários (pedido de 15/12/2026): o texto guarda `<@id>` e as respostas trazem `mentions` (quem quem lê pode ver; o resto aparece como "@alguém"). No máximo 5 pessoas por comentário. Quem é marcado e pode ler a resenha recebe `review_mention` ("marcou você em um comentário"); a dona da resenha e quem escreveu o comentário respondido continuam recebendo só `review_comment`. Ao editar, só quem entrou agora recebe aviso. `GET /reviews/{kind}/{id}/mentions?q=` sugere até 8 pessoas que podem ler a resenha, primeiro quem está na conversa e quem você segue. Avisos e textos salvos mostram "@Nome". Avisos de comentário e de marcação abrem a tela da resenha (`review` no aviso). Sem migration: hoje ninguém tem nome de usuário, então a marcação é pela pessoa, não pelo @usuário. `GET /reviews/{kind}/{id}` só traz `entry` com `?with=entry` (os testes de migração antigos usam a rota sem as tabelas novas). Testes: `CommentMentionTest` (6), unitários e o de ponta a ponta do feed.

## Mensagens privadas — plano de 15/12/2026

Objetivo: conversas privadas entre duas pessoas, com texto e envio de anime, personagem, resenha ou tier list, seguras desde a primeira versão (solicitações, bloqueio, denúncia e limite contra spam). Não é criptografia de ponta a ponta: as mensagens ficam no banco, e isso entra na política de privacidade (etapa 9).

### Como é hoje
- Não há mensagens. O mais perto são os comentários de resenha e as notificações (`notifications`, com `social_kind`, verificadas por `SocialNotification::visibleTo`), que a web consulta a cada 60 s.
- Já existem e serão reaproveitados: bloqueio nos dois sentidos (`blockedUserIds`, `hasBlockedInteractionWith`), contas suspensas (`active()`), e-mail verificado (`verified`), limites por minuto (`throttle:social`), denúncias (`ContentReport`, com uma coluna por tipo de alvo) e a moderação que esconde conteúdo (`ModerationController`).

### Etapa 1 — Base das conversas (backend)
- Arquivos: migrations `conversations`, `conversation_participants`, `messages` e `users.message_privacy`; models; `ConversationController`, `MessageController`; serviço `Messaging` (quem pode escrever); contrato OpenAPI.
- Dados:
  - `conversations`: uma por par (`user_low_id`, `user_high_id` únicos), `last_message_at`.
  - `conversation_participants`: `conversation_id`, `user_id`, `state` (`active`, `request`, `declined`), `last_read_message_id`, `archived_at`.
  - `messages`: `conversation_id`, `sender_id`, `body` (até 2000), anexo opcional (`attachment_type` + `attachment_id`), `deleted_at`, `created_at`. Índice por (`conversation_id`, `id`).
- Rotas:
  - `GET /conversations?folder=inbox|requests` com cursor;
  - `POST /conversations` `{user_id}` acha ou cria a conversa do par;
  - `GET /conversations/{id}/messages?before=` (30 por vez) e `?after=` para as novas;
  - `POST /conversations/{id}/messages`, `DELETE /messages/{id}`;
  - `POST /conversations/{id}/accept|decline`, `PATCH /conversations/{id}/read`;
  - `GET /conversations/unread-count`.
- Quem pode escrever (`message_privacy`): `everyone` (padrão), `following` (só quem eu sigo) ou `nobody`. Nunca: com bloqueio em qualquer sentido, conta suspensa ou e-mail não verificado.
- Solicitações: se a destinatária não segue quem escreve, a conversa chega em **Solicitações**. Até aceitar, quem escreve manda só 1 mensagem. Recusar esconde a conversa para ela, sem avisar quem escreveu.
- Apagar mensagem: some para as duas pessoas e fica "Mensagem apagada". Sem edição na primeira versão.
- Visto: a conversa traz o `last_read_message_id` da outra pessoa; a web mostra "Visto" abaixo da última mensagem sua que ela já leu.
- Aceite: duas contas conversam; uma terceira não lê nem escreve em nada (404); quem não é seguido cai em Solicitações; `nobody` impede conversas novas.

### Etapa 2 — Segurança (backend, junto com a etapa 1)
- Bloqueio: impede mensagens novas nos dois sentidos na hora. A conversa fica só leitura para quem bloqueou e some para quem foi bloqueado.
- Denúncia: `content_reports.message_id`, com uma cópia congelada da mensagem denunciada e das 10 anteriores da conversa (`context`). A moderação vê só essa cópia, nunca a conversa inteira. Resolver pode esconder a mensagem (`hidden_at`) e suspender a conta, como já acontece com comentários.
- Limites: 30 mensagens por minuto (o `social` de hoje), no máximo 10 conversas novas por dia, e contas com menos de 24 horas só respondem.
- Aviso: notificação "enviou uma mensagem" só na primeira mensagem não lida de cada conversa (sem acumular), nunca para solicitações recusadas.
- Aceite: testes de bloqueio nos dois sentidos, denúncia com o contexto, limite diário e conta nova.

### Etapa 3 — Envio de anime, personagem, resenha e tier list (backend)
- O anexo guarda só a referência (`franchise`, `character`, `review:{kind}`, `tiers:{category}` de quem envia). Ao ler, a API confere o acesso **de quem lê** com as regras que já existem (`available()`/adulto, `ReviewAccessService::canRead`, visibilidade do perfil para tiers) e monta o cartão. Sem acesso: "Conteúdo indisponível".
- Aceite: enviar uma resenha privada não mostra o texto a quem não pode lê-la; tornar algo privado depois esconde o cartão na hora.

### Etapa 4 — Telas (frontend)
- Arquivos: `MessagesPage.vue` (lista com as abas Conversas e Solicitações), `ConversationPage.vue` (`/mensagens/:id`), caixa de mensagem, cartões de anexo, `messagesApi`, tipos, rotas.
- Botão "Enviar mensagem" no perfil; opção "Enviar por mensagem" no compartilhar da resenha, da página do anime, do personagem e da tier list.
- Contador de não lidas no menu. Atualização a cada 5 s com a conversa aberta e a aba visível; a lista e o contador usam a consulta de 60 s que já existe.
- Configuração "Quem pode me enviar mensagens" na página de privacidade.
- Aceite: computador e celular, temas claro e escuro, teclado (Enter envia, Shift+Enter quebra linha) e leitor de tela.

### Etapa 5 — Tempo real com Laravel Reverb (aprovado em 15/12/2026)
- Dependências: `laravel/reverb` na API e `laravel-echo` + `pusher-js` na web. Serviço `reverb` novo no Compose e no playbook, atrás do Nginx (WebSocket).
- Canal privado por conversa (`conversation.{id}`), autorizado pelas mesmas regras de leitura, e canal da pessoa (`user.{id}`) para o contador de não lidas. Eventos: mensagem nova, mensagem apagada e visto.
- A consulta a cada 5 s continua como reserva quando a conexão cai.
- Aceite: a mensagem e o "Visto" aparecem na outra conta sem recarregar; com o Reverb parado, a conversa continua funcionando pela consulta.

### Testes
- API: conversa entre duas contas; terceiro sem acesso; solicitações (1 mensagem, aceitar, recusar); `message_privacy`; bloqueio nos dois sentidos; suspensão; denúncia com contexto congelado; limites; anexos reavaliados para quem lê; contador de não lidas; paginação sem repetir.
- Web: unitários dos textos e do agrupamento por dia; ponta a ponta com duas contas trocando mensagens e uma resenha enviada.
- Desempenho: lista e conversa em até 150 ms na cópia local, medido como no feed.

### Decisões (15/12/2026)
1. Por padrão, todo mundo pode escrever; quem você não segue cai em Solicitações.
2. Quem não é seguido manda 1 mensagem até ser aceito.
3. "Visto" aparece quando a outra pessoa lê.
4. Só conversas entre duas pessoas, sem grupo.
5. A denúncia leva a mensagem e as 10 anteriores.
6. No máximo 10 conversas novas por dia; conta com menos de 24 horas só responde.
7. Laravel Reverb aprovado para o tempo real (etapa 5).
8. Banco: três tabelas novas e uma coluna em `users`. A aplicação no banco local, e depois no servidor, só com o seu sim e backup antes.

### Situação em 15/12/2026
- Etapas 1 e 2 feitas: migration `2026_12_17_100000_create_private_messages` (`conversations`, `conversation_participants`, `messages`, `message_reports` e `users.message_privacy`), serviço `Messaging`, `ConversationController`, `MessageController`, `MessageReportController`, configuração na privacidade e contrato. Testes: `PrivateMessagesTest` (10).
- Mudanças em relação ao plano: as denúncias de mensagem ficam numa tabela própria (`message_reports`), porque `content_reports` tem regras de alvo que exigiriam reconstruir a tabela; a moderação usa `/moderation/message-reports`. O aviso de mensagem nova é o contador de não lidas (`/conversations/unread-count`), sem entrar na lista de notificações; no tempo real (etapa 5) ele chega pelo canal da pessoa.
- Preferências mudam só conversas novas: quem já conversa continua até alguém bloquear.
- Na cópia local (PostgreSQL), a migration levou 0,6 s e a lista de conversas respondeu em cerca de 100 ms na primeira chamada.
- Etapa 3 feita: serviço `MessageAttachments`. Ao enviar, `attachment` `{type, id, kind}` (anime, personagem, resenha com o tipo, tier list com a categoria e o dono) só passa se quem envia vê o item. Ao ler, o cartão é montado com o acesso de quem lê (adulto, `ReviewAccessService`, perfil da tier list); sem acesso vem `{type, available: false}`. Resenha com spoiler vai sem trecho. Apagar a mensagem tira o anexo. Itens repetidos na página são conferidos uma vez. Testes: `MessageAttachmentsTest` (6).
- Etapa 4 feita na web: "Mensagens" no menu, com contador de conversas não lidas e solicitações (atualizado a cada 30 s); `/mensagens` com as abas Conversas e Solicitações e `/mensagens/{id}` com a conversa (duas colunas em telas largas, uma no celular). Na conversa: separador por dia, "Visto" na última mensagem lida, carregar anteriores, apagar a própria mensagem, denunciar a da outra pessoa, Aceitar e Recusar nas solicitações, aviso quando não dá para enviar. Novas mensagens e o "Visto" chegam a cada 5 s com a conversa aberta. Botão "Mensagem" no perfil; "Enviar" no anime, personagem, resenha e tier list, para quem já conversa ou por busca, com recado opcional. Privacidade: "Quem pode começar uma conversa com você". O seeder dos testes de navegador deixa as contas com uma semana. Testes: `tests/messages.test.ts` (5) e um Playwright com duas contas.
- Redesenho das telas: `/mensagens` ocupa a tela inteira (`meta.fullscreen`: sem rodapé, menu recolhido, barra do topo só no celular) e trocar de conversa não recria a página (`meta.viewKey`). Atalho no canto inferior direito a partir de 768 px (`MessageDock`): prévia da não lida, lista e conversa rápida. Balões agrupados por sequência (`messageRows`), "Nova mensagem" com busca de pessoas.
- Migration aplicada no banco local em 15/12/2026, com backup `favespace-antes-mensagens-20261215-021738.dump`.
- Etapa 5 feita: `laravel/reverb`, `laravel-echo` e `pusher-js`; evento `ConversationChanged`, serviço `Realtime`, `POST /broadcasting/auth` e `realtime_key` na sessão; na web, `useRealtime`. Serviço `reverb` no Compose, no CI e no playbook, atrás dos dois Nginx em `/app/`.
- Mudança em relação ao plano: um canal só, o da pessoa (`user.{id}`), em vez de também um por conversa. Quem recebe é decidido a cada aviso, então bloquear ou suspender vale na hora, e o aviso leva só números, nunca o texto.
- Limites conhecidos: sem conexão, apagar uma mensagem só aparece do outro lado ao reabrir a conversa; o Reverb aceita até 900 conexões sem a extensão uv. O Compose e o Nginx com o Reverb passaram no job Docker staging do CI.

## Celular: instalar o site e receber notificações — plano de 15/12/2026

Objetivo: abrir o FaveSpace pela tela inicial, como um aplicativo, e avisar no aparelho sobre mensagens e interações, com texto discreto e escolha por tipo. Continua sendo o mesmo site: nada de loja de aplicativos.

### Como é hoje
- O site só tem `favicon.svg`. Não há manifest, ícones PNG nem service worker.
- O login dura 2 horas sem uso (`SESSION_LIFETIME=120`) e não há "continuar conectado". Num aplicativo instalado, a pessoa teria de entrar de novo quase toda vez, e a notificação abriria a tela de login.
- As notificações passam por `ShouldQueue` no canal `database`, com `shouldSend` conferindo acesso na hora. Mensagens não entram nessa lista: têm contador próprio e chegam pelo Reverb só com o site aberto.
- O worker atende uma fila só (`default`), a mesma das importações.

### Regras dos aparelhos
- Notificação exige HTTPS. `http://localhost` é aceito pelos navegadores, então dá para testar no computador e, por cabo USB, num Android. Por um endereço HTTP comum não funciona.
- iPhone: a partir do iOS 16.4, só com o site instalado na tela inicial, e a permissão só pode ser pedida num toque.
- Chrome: exige manifest com nome, ícones de 192 e 512 px, `start_url` e `display`.

### Etapa 1 — Site instalável (frontend)
- Arquivos: `public/manifest.webmanifest`, `public/icons/*`, `public/sw.js`, `public/offline.html`, `index.html`, `src/composables/useInstall.ts`, `docker/default.conf.template`, `docker/nginx.conf`.
- Manifest com `id` e `start_url` fixos, `display: standalone`, ícones de 192, 512, 512 adaptável (maskable) e 180 para iPhone. Saem do `favicon.svg` atual e são provisórios até a etapa da identidade visual. O `id` não muda depois: mudá-lo cria outro aplicativo e perde as permissões.
- Service worker mínimo: só mostra uma página "Sem conexão" quando a navegação falha. Não guarda respostas da API nem páginas com dados da pessoa.
- Nginx: tipo correto para o manifest e `no-cache` no `sw.js`, para a versão nova valer na visita seguinte.
- Área segura do celular (recorte da câmera e barra de gestos) no menu, na conversa e nos avisos.
- "Instalar aplicativo" nas configurações: botão no Android e no computador; no iPhone, o passo a passo do Safari. Some quando já está instalado. Sem janela que aparece sozinha.
- Aceite: instala no Chrome e abre em tela cheia; sem rede, mostra a página "Sem conexão"; depois de sair da conta, nenhum dado pessoal fica guardado pelo service worker.

### Etapa 2 — Continuar conectado (backend e frontend)
- "Continuar conectado neste aparelho" na tela de entrar, com o "lembrar" do próprio Laravel. A coluna `remember_token` já existe, então não há migration.
- Validade de 60 dias. Sair de todos os aparelhos e trocar a senha já renovam o `remember_token`: conferir com testes que derrubam também esse login.
- Sair vale só para o aparelho atual (`logoutCurrentDevice`): o `logout` do Laravel renova o token e desconectaria os outros aparelhos lembrados.
- Conta suspensa continua sem acesso, mesmo lembrada.
- Aceite: com a sessão vencida, quem marcou a opção continua dentro; quem não marcou entra de novo.

### Etapa 3 — Aparelhos e preferências (backend)
- Dependência nova (precisa de aprovação): `minishlink/web-push` 11, que faz a criptografia exigida pelo padrão. Na simulação com o nosso `composer.lock` entram 10 pacotes, sem alertas de segurança. Pede só `curl`, `mbstring` e `openssl`. A alternativa `laravel-notification-channels/webpush` traz os mesmos 10 e mais um, com tabela e envio próprios que teríamos de contornar.
- Migration aditiva: tabela `push_subscriptions` (pessoa, endereço, impressão do endereço única, chaves, nome do aparelho, último uso, falhas), `users.push_preferences` e `conversation_participants.last_pushed_at`.
- Rotas: listar, registrar e remover aparelhos, enviar um teste e salvar preferências. Exigem login; no máximo 10 aparelhos por pessoa.
- Segurança: o endereço vem do navegador e o servidor faz um pedido para ele. Aceitar só HTTPS e só os serviços conhecidos (Google, Apple, Mozilla, Microsoft), sem seguir redirecionamento. Senão, alguém poderia fazer o servidor acessar a rede interna.
- O endereço e as chaves nunca voltam pela API nem vão para o log.
- Um aparelho pertence a uma pessoa por vez: entrar com outra conta troca o dono. Sair da conta remove o aparelho; sair de todos, trocar a senha ou ser suspenso remove todos.
- Par de chaves VAPID no `.env`, criado uma vez por ambiente por um comando. Trocar as chaves obriga todos a ativar de novo. Sem chaves, a função fica desligada e a tela não a oferece.

### Etapa 4 — Envio (backend)
- Serviço `PushNotifier` e job `SendPush` na fila `push`. O worker passa a atender `push,default`, com as notificações na frente.
- O job confere tudo de novo na hora do envio: conta ativa, bloqueio, preferência, item ainda visível e ainda não lido.
- Mensagens: espera 10 segundos e não envia se a pessoa já leu. Uma notificação por conversa, que substitui a anterior, com no máximo uma a cada 5 minutos por conversa.
- Tipos e padrão: mensagens, comentários e marcações, pedidos para seguir (e aceites), estreias → ligados. Solicitações de mensagem → ligado, sem o nome. Curtidas e salvos → desligado.
- Texto: "Ana enviou uma mensagem", nunca o conteúdo. A opção "Esconder nomes" troca por "Você tem uma mensagem nova". Resenha com spoiler nunca leva trecho.
- Formato compatível com o padrão declarativo da Apple (`web_push: 8030`), que também serve aos outros navegadores pelo service worker.
- Endereço inexistente (404 ou 410): apagar. Serviço ocupado (429 ou 5xx): tentar de novo mais tarde, respeitando `Retry-After`. Nada disso atrasa quem enviou a mensagem.
- Aceite: terceiro, bloqueado ou suspenso não gera notificação; mensagem lida em 10 segundos não notifica; falha no serviço externo não afeta o envio da mensagem.

### Etapa 5 — Telas e service worker (frontend)
- Página "Notificações" nas configurações: ativar neste aparelho, escolher por tipo, esconder nomes, ver e remover aparelhos, enviar um teste.
- A permissão do navegador só é pedida nesse botão. Se a pessoa já negou, a tela explica como liberar. No iPhone sem instalar, mostra primeiro como instalar.
- Tocar na notificação abre a conversa ou a resenha, aproveitando a janela já aberta. Só aceita endereços do próprio site.
- Número no ícone com as conversas não lidas, onde o aparelho permite; zera ao sair da conta.
- Aceite: ativar, receber o teste, tocar e cair na tela certa; sair da conta para de notificar o aparelho.

### Etapa 6 — Servidor e documentação
- Compose e playbook: chaves VAPID no arquivo de ambiente, fila `push` no worker. O servidor precisa alcançar pela porta 443 os endereços de Google, Apple, Mozilla e Microsoft; confirmar com quem cuida da rede.
- Contrato OpenAPI, `docs/ARCHITECTURE.md`, `docs/DECISIONS.md` e o texto de privacidade da etapa de publicação.

### Testes
- API: registro, troca de dono, limites, endereços recusados (HTTP, IP interno, domínio parecido), preferências, bloqueio, suspensão, lida antes do envio, intervalo por conversa, 404/410/429 com o serviço externo simulado; login lembrado, sair e trocar a senha. SQLite e PostgreSQL.
- Web: unitários do texto, do destino do toque e do estado (instalado, negado, sem suporte); ponta a ponta com manifest, service worker, página "Sem conexão" e tela de configurações.
- À mão: Chrome no computador e Android por cabo, em `localhost`. iPhone e Android sem cabo ficam para a etapa de publicação, quando houver HTTPS.
- Observação do ambiente: no Windows daqui, o PHP não encontra o `openssl.cnf` e não consegue criar a chave exigida. Com `OPENSSL_CONF` apontando para `extras/ssl/openssl.cnf` da instalação, funciona. Entra na documentação e na configuração dos testes.

### Ordem e entrega
- 1 sozinha (PR da web) → 2 (API, depois web) → 3 e 4 (PR da API) → 5 (PR da web) → 6 junto com 3 e 4. As etapas 1 e 2 já servem sem as notificações.

### Riscos
- Celulares com economia de bateria podem atrasar ou segurar notificações; isso não se resolve no site.
- O envio passa por Google, Apple, Mozilla ou Microsoft. O conteúdo vai criptografado, mas essas empresas veem que houve um aviso e quando.
- No iPhone, o aplicativo instalado não compartilha o login do Safari: a pessoa entra uma vez de novo.

### Decisões (aprovadas em 15/12/2026)
1. Aprovar a dependência `minishlink/web-push`.
2. "Continuar conectado" por 60 dias, opção desmarcada por padrão no navegador e marcada no aplicativo instalado.
3. Mostrar o nome de quem escreveu na tela bloqueada, sem o texto, com opção de esconder.
4. Padrão por tipo: tudo ligado, menos curtidas e salvos.
5. Banco: uma tabela nova e duas colunas. A aplicação no banco local e no servidor só com autorização e backup antes.

### Situação em 15/12/2026
- Etapa 1 feita e integrada: manifest, ícones provisórios, service worker só com a página "Sem conexão", tela `/configuracoes/aplicativo` e áreas seguras. O Chrome não aponta nenhum impedimento para instalar. Falta conferir num celular de verdade.
- Etapa 2 feita: `remember` em `/login` e `/register` (60 dias, `auth.guards.web.remember`) e a opção na tela de entrar, marcada por padrão no aplicativo instalado. Sair de todos os aparelhos, trocar a senha ou suspender a conta encerram também os logins lembrados. Testes: `RememberLoginTest` (4). Limite conhecido: os 60 dias valem no cookie do navegador; o servidor não guarda uma validade por aparelho.
- Etapas 3, 4 e a parte do servidor da 6 feitas: migration `2026_12_18_100000_add_push_notifications`, rotas `/me/push`, `PushNotifier`, `SendPush`, `PushSender`, comando `push:keys`, fila `push,default` no worker e chaves criadas pelo playbook. Testes em `tests/Feature/Push`. Ajustes em relação ao plano: as interações também esperam 10 segundos; uma mensagem que chega dentro dos 5 minutos da conversa espera o fim deles, em vez de se perder; repetir a mesma curtida ou pedido para seguir não avisa de novo por 1 hora; o teste é enviado na hora, sem a fila. A migration foi aplicada no banco local em 15/12/2026, com backup; no servidor, ainda não.
- Etapa 5 feita: página `/configuracoes/notificacoes` (ativar, testar, escolher tipos, esconder nomes, ver e remover aparelhos), `push` e `notificationclick` no service worker, número no ícone e cadastro desfeito ao sair ou ao entrar com outra conta. Entrega real conferida neste computador, com banco descartável, no Edge (1 vez) e no Chrome (5 vezes): o teste chega em cerca de 1 segundo e a mensagem em 10 a 12, sem o texto. Numa das cinco vezes no Chrome, a mensagem foi aceita pelo Google e não apareceu em 60 segundos; não se repetiu e a causa não foi encontrada. O primeiro cadastro no Chrome pode passar de meio minuto: o limite é de 90 segundos, com aviso na tela. Os toques foram simulados. Falta conferir Android, iPhone e o número no ícone em aparelhos de verdade.
- Testes da web: `tests/push.test.ts` e `tests/e2e/push.spec.ts`, que usa o Chromium completo, porque o reduzido sempre nega notificações.

## Avisos de seguidores novos e de atividades (15/12/2026)

- Objetivo: avisar quando alguém segue um perfil público e, para quem ligar o sininho de uma pessoa, quando ela publica uma resenha ou conclui um anime. Regras em `docs/DECISIONS.md`.
- API: migration `2026_12_19_100000_add_activity_notices_to_follows` (duas colunas em `follows`), `PATCH /users/{user}/follow`, `NewFollower`, `FollowedPersonActivity`, `NotifyFollowedActivity` (fila padrão, 5 minutos de espera) e `FollowedActivity`. Preferência `activity` para o aparelho.
- Web: seguir de volta no próprio aviso, seguidores do mesmo dia numa linha só, botão "Avisar novidades" no perfil e a preferência nova.
- Testes: `tests/Feature/FollowNoticesTest.php`, `tests/notifications.test.ts` e `tests/e2e/follow.spec.ts`.
- Pendente: aplicar a migration no banco local e no servidor, só com autorização e backup. Aplique antes de publicar o código novo, que lê as colunas em todo perfil.

## Depois da abertura: manutenção, papéis, cadastro e acesso — plano de 19/12/2026

Objetivo: deixar a produção administrável e corrigir o que apareceu no primeiro teste com pessoas de fora, sem derrubar o site para quem estiver usando.

### Como é hoje
- A produção não tem nenhum admin. A única conta (`victor`) tem o papel `user`. As telas `/admin/desafios`, `/admin/citacoes`, `/admin/denuncias` e `/admin/descricoes` já existem, mas ninguém consegue abri-las. Também não há comando para dar papel a uma conta.
- Os papéis são `admin` (todas as permissões), `editor` (importar animes e personagens) e `user`. A moderação já existe e depende de `users.manage` (denúncias, suspensão, mensagens denunciadas) e de `challenges.manage` (aprovar desafios).
- A produção tem 0 desafios. Com banco inicial, o deploy só roda o `RolesAndPermissionsSeeder`. O `ChallengeSeeder` pode rodar de novo sem duplicar (`seed_key`).
- Durante o deploy, o site fica cerca de um minuto fora, e o Caddy devolve uma página de erro em branco.
- Na escolha inicial de animes, as escolhas ficam só na memória da janela (`OnboardingDialog.vue`): atualizar a página perde tudo.
- Sem e-mail confirmado, a pessoa entra e faz a escolha inicial. Comentar, seguir e participar de desafios ficam bloqueados (`verified` e `EnforceApiLimits`).
- As sessões do site ficam na tabela `sessions`, com IP, navegador e última atividade, mas somem ao sair ou vencer. Não há histórico de acessos nem tela para isso.
- Não há login com Google. A coluna `users.password` é obrigatória.

### Etapa 1 — Página de atualização (servidor)
- Arquivos: `deploy/caddy/Caddyfile`, `deploy/caddy/compose.yaml`, `deploy/caddy/manutencao/index.html`, README.
- Quando a web não responde (502, 503 ou 504), o Caddy mostra "Estamos atualizando, volte em instantes", com status 503 e `Retry-After: 60`. Em `/api/*` e `/share/*`, responde em JSON, para o site aberto mostrar o próprio aviso em vez de quebrar.
- A página é um HTML único, com estilo embutido, as cores da marca e recarga sozinha a cada 30 segundos. Não carrega nada de fora (a CSP continua valendo).
- Aceite: com a web parada, `https://favespace.com.br` mostra a página com 503; `/api/v1/me` responde JSON 503; ao religar, a página volta sozinha.
- Testes: ensaio com o Caddy e a web parada no Docker daqui; `caddy validate`.

- **Feita em 19/12/2026 (falta publicar):** regra `handle_errors 502 503 504` no `Caddyfile`, página `deploy/caddy/manutencao/index.html` sem script (recarrega a cada 20 segundos pelo `meta refresh`, com CSP própria), JSON 503 em `/api`, `/sanctum`, `/broadcasting` e `/share`. O Caddy passa a montar a pasta `deploy/caddy` inteira (a montagem de um arquivo só continuaria vendo o Caddyfile antigo depois do `git pull`). O deploy confere o Caddyfile antes de parar o site e o recarrega no fim. Ensaio com Caddy local: 503 com a web fora, JSON na API, 200 com a web de volta, `www` redirecionado. Se a cor da marca mudar, a página também muda.

### Etapa 2 — Admin e moderador (backend e frontend)
- Papel novo `moderator`, com `users.view`, `users.manage` e `challenges.manage`: vê denúncias, apaga comentários e posts denunciados, suspende contas e aprova desafios. Não mexe no catálogo, nas citações nem nas descrições.
- Regras: moderador não suspende admin nem outro moderador. Só o admin dá ou tira papéis. Conta admin não pode ser excluída (já é assim).
- Conta oficial `favespace`, separada da conta pessoal. O nome é reservado (`Usernames::RESERVED` recusa qualquer nome com "favespace"), então só um comando cria: `users:create-admin {email}`, que cria a conta com o e-mail já confirmado, perfil privado, fora das sugestões de quem seguir e sem escolha inicial de animes, e manda o link de "definir senha" para o e-mail. Recusa se a conta já existir.
- Comando `users:role {username} {papel} {--remove}`, para dar ou tirar papéis pelo servidor. Registra o evento em `moderation_events`.
- Tela: na página de denúncias, o admin dá ou tira "moderador" de uma conta. O menu de admin mostra a cada papel só o que ele pode abrir.
- Arquivos: `RolesAndPermissionsSeeder`, comando novo, `AccountSuspensionController`, controller de papéis, rotas, OpenAPI, `ReportsAdminPage.vue`, `useAdmin`, testes.
- Aceite: moderador abre denúncias e desafios e recebe 403 no catálogo; não suspende admin; comando dá e tira papel.
- **Na produção, depois do deploy** (com backup antes, como o deploy já faz): `users:create-admin <e-mail da conta oficial>` e `db:seed --class=ChallengeSeeder`. A conta pessoal continua `user`; pode virar moderador pela tela, se você quiser.

- **Feita em 19/12/2026 (falta publicar):** papel `moderator` e permissão `roles.manage` (só admin) no `RolesAndPermissionsSeeder`; serviço `StaffRoles` (conta suspensa não recebe papel; o site nunca fica sem admin; o histórico registra `role_granted` e `role_revoked` quando o pedido vem da tela); rotas `GET`/`POST /moderation/team` e `DELETE /moderation/team/{user}`; comandos `users:create-admin` e `users:role`; a conta `favespace` fica fora das sugestões de quem seguir. Moderador não suspende admin nem outro moderador. Web: tela `/admin/equipe`, só com `roles.manage`. O menu de admin já mostrava a cada papel só o que ele pode abrir. Testes: `StaffRolesTest` (4), `AuthTest` e `team.spec.ts`. O papel novo entra no banco pelo seeder que o deploy já roda. Os desafios oficiais entram por um deploy com `-e '{"favespace_extra_seeders": ["ChallengeSeeder"]}'` (variável nova para seeders de uma vez só).

### Etapa 3 — Escolha inicial sobrevive a atualizar a página (frontend)
- Guardar passo, animes escolhidos, notas e pessoas seguidas no `localStorage`, numa chave com o id da conta. Apagar ao concluir, ao sair da conta e ao entrar com outra.
- Guardar só ids e o mínimo para mostrar o cartão (nome e capa). Nada de e-mail ou token.
- Aceite: escolher 3 animes, atualizar, continuar com os 3; outra conta no mesmo navegador não vê as escolhas da primeira.
- Testes: unitário do armazenamento e ponta a ponta com recarga no meio.

### Etapa 4 — Confirmar o e-mail antes de usar (backend e frontend)
- Sem e-mail confirmado, a pessoa entra, mas só vê a tela "Confirme seu e-mail": endereço usado, reenviar (com o limite atual), trocar o e-mail, sair e excluir a conta.
- A API passa a recusar o resto (inclusive a escolha inicial e as leituras), com 403 e um código próprio que a web reconhece. Ficam liberados `me`, reenviar, confirmar, trocar e-mail, sair e excluir.
- Contas já existentes sem confirmação caem na mesma tela na próxima visita.
- Trocar o e-mail (hoje não existe): em Conta, com a senha atual. O endereço novo só vale depois de confirmado pelo link enviado a ele; até lá, o antigo continua. O endereço antigo recebe um aviso da troca. Vale para todas as contas, inclusive a `favespace`, e é a mesma função da tela de "confirme seu e-mail".
- Aceite: conta nova não chega à escolha de animes antes de confirmar; depois do link, segue normalmente.
- Testes: API (rotas liberadas e bloqueadas), web (redirecionamento e reenviar), ponta a ponta com Mailpit.
- Feita em 21/12/2026, sem commit. API: middleware `EnsureEmailVerified` no grupo autenticado (403 `EMAIL_UNVERIFIED`), liberando `GET /user`, reenviar, `PUT`/`DELETE /me/email`, trocar a senha, aceitar os termos, excluir a conta e sair; `EnforceApiLimits` deixa de cuidar disso. Coluna nova `users.pending_email` (migration `2026_12_30_100000`); `PUT /me/email` (senha atual; recusa o mesmo endereço e o de outra conta) manda o link assinado (60 min) ao endereço novo, e pedir outro ou cancelar invalida o anterior; `GET /email/change/{id}/{hash}` troca, marca o e-mail como confirmado, avisa o endereço antigo (mascarado) e leva a `/email-confirmado?status=trocado|em-uso|expirado`. Web: `VerifyEmailScreen` no lugar do site para quem não confirmou (Já confirmei, Reenviar, Trocar e-mail, Sair, Excluir conta; confere de novo ao voltar à aba), "Trocar e-mail" em Conta com a troca pendente e "Cancelar troca", o tempo real só conecta com e-mail confirmado, `VerifyBanner` removido. Testes: `EmailChangeTest` (5), os antigos ajustados à regra nova e `email-verification.spec.ts` (2); sem Mailpit: o link de troca é gerado como o da API. Falta migrar o banco local (com backup) antes de copiar a API.

### Etapa 5 — Acessos e sessões para a moderação (backend e frontend)
- Tabela nova `access_logs`: conta, IP, navegador resumido, tipo (entrou, saiu, falhou, trocou a senha) e data. Apagada depois de 6 meses por uma tarefa diária. É o registro que o Marco Civil (art. 15) pede.
- Colunas novas em `users`, que ficam enquanto a conta existir: `last_login_at`, `last_seen_at` (atualizada no máximo a cada 5 minutos) e `password_changed_at`. Já existem: `created_at`, `email_verified_at`, `onboarded_at`, `terms_accepted_at`, `username_changed_at`, `suspended_at` e `deletion_requested_at`.
- Tela `/admin/acessos`, **só para admin**: buscar por nome de usuário, e-mail ou IP. Ficha da conta: criação, e-mail confirmado, termos aceitos, último login, última atividade, última troca de senha e de nome, situação (ativa, suspensa, exclusão pedida), papéis, denúncias recebidas e feitas, aparelhos com notificação, sessões abertas e o histórico de acessos. Botão para encerrar todas as sessões. Moderador não vê IP nem e-mail.
- Política de privacidade: o que é guardado, por quanto tempo e para quê (segurança e prevenção de fraude, legítimo interesse).
- Arquivos: migration (tabela e colunas), model, listener dos eventos de login, middleware da última atividade, tarefa de limpeza, controller, rotas, OpenAPI, página nova, `pages/legal`, testes.
- Aceite: entrar gera registro com IP certo atrás do Caddy; moderador recebe 403; registros com mais de 6 meses somem.
- Feita em 21/12/2026, sem commit. Migration `2026_12_31_100000`: tabela `access_logs` (conta sem chave estrangeira, para o registro ficar os 6 meses mesmo depois da conta apagada; evento, IP, navegador resumido como "Chrome · Windows", sem guardar o texto inteiro) e `users.last_login_at`, `last_seen_at` e `password_changed_at` (preenchida com a data de criação para as contas que já existem; nula fica para quem nunca teve senha própria, na etapa 6). `AccessLog::record` direto nos fluxos, em vez de listeners: cadastro, login, falha (senha errada ou conta suspensa, também sem conta), sair, sair de todos, trocar e recuperar a senha, trocar o e-mail e sessões encerradas pela administração. `TouchLastSeen` no grupo autenticado (no máximo a cada 5 min; sem a coluna, no meio de um deploy, não grava). Limpeza: `model:prune` do `AccessLog` todo dia às 04:00. Permissão nova `accounts.access`, só do admin: `GET /moderation/accounts?q=` (nome, e-mail ou começo do IP), `GET /moderation/accounts/{user}` (ficha), `GET .../access-logs` (cursor, 50 por vez) e `POST .../revoke-sessions` (com motivo, no histórico da moderação). Web: `/admin/acessos` com busca, ficha, sessões abertas, aparelhos com notificação, histórico e "Encerrar todas". Política de privacidade atualizada e `config/legal.php` na versão `2026-12-21` (dado novo coletado), então todas as contas aceitam de novo no próximo acesso. Pedido de 21/12/2026: "Online agora" na mesma tela, com quem usou o site nos últimos 5 minutos (pela última atividade, não pelas sessões abertas, que duram semanas com "Lembrar de mim"), até 100 contas, e quantas usaram nas últimas 24 horas; `GET /moderation/accounts/online`, atualizado a cada 30 s com a aba visível. Testes: `AccountAccessTest` (8) e `access-admin.spec.ts`.

### Etapa 6 — Entrar com o Google (backend e frontend)
- Dependência nova (precisa de aprovação): `laravel/socialite`.
- Você cria no Google Cloud um cliente OAuth "Aplicativo da Web", com a tela de consentimento (nome, logo, política de privacidade) e o retorno `https://favespace.com.br/api/v1/auth/google/callback`. As chaves vão só para o `.env.production` no servidor.
- E-mail do Google que já tem conta: liga as duas e entra, só quando o Google confirma o e-mail (`email_verified`). E-mail diferente não liga sozinho: a pessoa liga o Google em Configurações → Conta, já com a conta aberta.
- Conta nova: já nasce com o e-mail confirmado (pula a tela "Confirme seu e-mail" da etapa 4) e passa pela escolha do nome de usuário e pelo aceite dos termos antes de entrar.
- A ligação é pelo identificador da conta Google (`sub`), não pelo e-mail: migration nova com `google_id` (único, pode ser nulo). Assim, trocar de e-mail (etapa 4) não desliga o Google. Antes de rodar no banco da aplicação, backup e coordenação, como sempre.
- Conta criada pelo Google recebe uma senha aleatória que ninguém conhece e fica marcada como "sem senha própria" (`password_changed_at` nulo, coluna da etapa 5). Entrar com e-mail ou nome de usuário e senha dá o erro comum, sem dizer como a conta foi criada. Para ter senha: "Esqueci a senha" ou "Criar senha" em Configurações → Conta.
- Desligar o Google só é permitido para quem tem senha própria, para ninguém ficar sem forma de entrar.
- Decidido em 19/12/2026, depois do plano da etapa B: a busca por e-mail ou nome de usuário não muda por causa do Google.
- Conta suspensa continua sem acesso; o login gera registro na tabela da etapa 5, que anota se a pessoa entrou com senha ou com o Google.
- Aceite: entrar e criar conta pelo Google; ligar com conta existente; recusar quando o Google não confirma o e-mail; ligar e desligar em Configurações; trocar de e-mail mantém o Google ligado; conta sem senha própria não desliga o Google.
- Testes: API com o Google simulado; à mão, na produção, com sua conta.
- Feita em 21/12/2026. `laravel/socialite` aprovado nesse dia; ele usa o `cacert.pem` do projeto e limite de 10 s (`services.google.guzzle`), porque não passa pelo `Http::globalOptions`. Testada no ambiente local com o Google de verdade. Migration `2027_01_01_100000`: `users.google_id` (único, pode ser nulo). Ida e volta do Google em `routes/web.php`, com sessão, sob `/api/v1/auth/google/` (`redirect`, `callback`, `pending`, `register`), porque o Google volta sem os cabeçalhos que o Sanctum usa e o `state` precisa da sessão; o Nginx já passa `/api` para a API. Limite próprio `google` (20 por minuto por IP), porque ida, volta e cadastro somam várias chamadas. Conta nova: o Google manda para `/entrar?modo=google`, onde a pessoa escolhe o nome de usuário e aceita os termos em até 30 minutos. Avisos da volta em `?google=` (cancelado, erro, nao-confirmado, outra-conta, suspensa, indisponivel, entre-primeiro, em-uso, ligado). `GET /auth/providers` diz se o botão aparece (só com as duas chaves). `POST /me/password` (criar senha, só sem senha própria) e `DELETE /me/google` (só com senha própria). Sessão com `has_password` e `google_linked`. Eventos novos no registro de acessos: `registered_google`, `login_google`, `password_created`, `google_linked`, `google_unlinked`. Conta sem confirmar com o mesmo e-mail que o Google confirma fica confirmada. Política de privacidade com a conta Google, ainda na versão `2026-12-21` (a etapa 5 ainda não foi para a produção). Chaves na produção: `FAVESPACE_GOOGLE_CLIENT_ID` e `FAVESPACE_GOOGLE_CLIENT_SECRET` no `.env.production`, passadas pelo `compose.yaml`. Testes: `GoogleAuthTest` (8) e `google.spec.ts` (2).

### Ordem e entrega
- 1 sozinha (só servidor; vai junto o ajuste dos endereços do Healthchecks) → 2 (API, depois web) e as duas operações na produção → 3 (web) → 4 (API, depois web) → 5 (API, depois web) → 6 (API, depois web).
- Cada deploy na produção só quando ninguém estiver testando. A partir da etapa 1, o deploy mostra a página de atualização.

### Riscos
- A etapa 4 trava quem não recebe o e-mail; por isso a tela oferece trocar o endereço e reenviar. Vale olhar o spam do Gmail e do Outlook antes de ligar.
- A etapa 5 guarda dados pessoais (IP). Acesso só de admin, finalidade só de segurança e prazo de 6 meses. Não é parecer jurídico.
- O Google pode pedir verificação da tela de consentimento se ela pedir mais que nome e e-mail; pediremos só isso. O login com Google não é cobrado, e a documentação do Google não liga a criação do cliente OAuth a uma conta de faturamento. Se o console pedir cartão, parar e rever.
- A conta `favespace` precisa de um e-mail que você leia, para recuperar a senha.

### Decisões (19/12/2026)
1. Moderador com `users.manage` e `challenges.manage`; não vê IPs nem e-mails. Aprovado.
2. Etapa 4: tela de "confirme seu e-mail" depois de entrar. Aprovado.
3. Etapa 5: histórico de 6 meses, mais a ficha da conta com último login e as outras datas. Aprovado.
4. Etapa 6: `laravel/socialite` e ligar contas pelo e-mail. Aprovado; dependência aprovada em 21/12/2026.
5. Admin é a conta oficial `favespace`, não a pessoal.
6. E-mail da conta `favespace`: apelido do Gmail por enquanto. No futuro, troca para um endereço `@favespace.com.br` pela função de trocar e-mail da etapa 4.
7. Banco: etapa 5 cria uma tabela e três colunas; etapa 2 cria um papel. Aplicar no banco local e no servidor só com autorização e backup antes.

## Correções e melhorias pedidas depois do primeiro teste — plano de 19/12/2026

Objetivo: corrigir o que apareceu usando o site publicado e deixar as telas de administração e de desafios no mesmo nível do resto. Fica antes das etapas 4 a 6 do plano anterior, salvo decisão em contrário.

### Como é hoje (conferido no código)
- Comentários (`ReviewComments.vue`): a caixa só tem "Comentar"/"Responder"; não há como fechar.
- Tela inicial (`HeroShowcase.vue`): a troca de destaque anima a imagem para os lados, e o container não corta o que sai dele; durante a animação aparece a barra horizontal.
- Feed (`FeedCard.vue`): o avatar recebe só o nome (`<UserAvatar :name>`), sem a foto, embora a API mande `user.avatar`.
- Feed vazio (`FeedPage.vue`): "Pessoas para seguir" fica dentro do bloco centralizado do aviso, e os nomes herdam o alinhamento ao centro.
- Citação da tela inicial: "Sugerir citação" leva ao personagem da citação mostrada; o formulário (`SuggestQuoteDialog`) exige um personagem fixo.
- Remover citação ou sinopse: some na hora com "Desfazer" no aviso; não pergunta antes.
- Sinopses: a tela é toda o lote em JSON. Citações não têm lote.
- Entrar: só com e-mail (`login` valida `email`).
- Aprovar uma citação sugerida não avisa quem sugeriu.
- Login com ilustrações: as três versões (painel lateral, tela inteira e mosaico) existiam só no laboratório externo; o site ficou com a minimalista (PR 88).

### Etapa A — Correções rápidas (frontend)
- "Cancelar" ao lado de "Comentar"/"Responder": fecha a caixa e limpa o texto; com texto escrito, pergunta antes de descartar.
- Tela inicial: cortar o que sai do destaque durante a troca (`overflow-hidden` no lugar certo) e conferir a 375, 768 e 1280 px.
- Feed: passar `item.user.avatar` (e o mesmo nos cartões de grupo e de desafio, se faltar).
- Feed vazio: "Pessoas para seguir" fora do bloco centralizado, alinhado como na Home.
- Remover citação, sinopse ou desafio na administração: `ConfirmDialog` padrão ("Remover esta citação?"), sem o desfazer depois.
- Aceite: nenhuma barra horizontal na tela inicial; foto no feed; nomes alinhados; remover pede confirmação.
- Status: concluída em 19/12/2026 (PRs 106 e 107).
- Testes: unitário onde houver lógica; ponta a ponta do cancelar e da confirmação.

### Etapa B — Entrar com nome de usuário (backend e frontend)
- O campo passa a ser "E-mail ou nome de usuário". Com `@`, procura o e-mail; sem, o nome (minúsculo, com ou sem o `@` na frente).
- O limite de tentativas vale para o que foi digitado normalizado e para o visitante, como hoje. A mensagem de erro continua a mesma para conta inexistente e senha errada.
- "Esqueci a senha" continua por e-mail.
- Testes: API (e-mail, nome, `@nome`, maiúsculas, suspensa, limite) e ponta a ponta.

#### Etapa B em detalhe (planejada em 19/12/2026)

Como é hoje (conferido no código):
- `POST /login` valida `email` como e-mail e procura `User::where('email', ...)` com as letras exatamente como foram digitadas. `Ana@Gmail.com` não acha `ana@gmail.com`.
- O limite `auth` é de 10 por minuto por IP e de 5 por minuto por `email + IP`.
- Na web (`AuthPage.vue`), o campo é "E-mail" com `type="email"`, e o erro aparece como "E-mail ou senha incorretos.".
- Nomes de usuário são únicos sem diferenciar maiúsculas (`lower(username)`), e `Usernames::normalize` tira o `@` e põe em minúsculas. Um nome antigo fica reservado em `username_holds` por um tempo, mas não serve para entrar.

API (`backend`):
1. `login` aceita um campo novo `login` (e-mail ou nome de usuário) e continua aceitando `email`, por causa das versões antigas do site e do aplicativo instalado. Exige um dos dois, com até 255 caracteres.
2. Regra: se o texto tem `@` no meio (`algo@dominio`), procura pelo e-mail, sem diferenciar maiúsculas (`lower(email) = lower(?)`). Senão, `Usernames::normalize` e procura `lower(username)`. Um `@` só no começo indica nome de usuário.
3. A resposta de erro continua igual (`401 Invalid credentials.`) para conta inexistente e senha errada, e o tempo de resposta também: com conta inexistente, compara com um hash falso, para não revelar quais nomes existem.
4. O limite por conta passa a usar o identificador normalizado (e-mail em minúsculas, ou o nome sem `@` e em minúsculas), para que trocar maiúsculas ou pôr `@` não dê mais tentativas.
5. Contas suspensas e com exclusão pendente seguem as mesmas regras de hoje.
6. OpenAPI: o corpo de `/login` ganha `login` e `email` deixa de ser obrigatório (um dos dois).
7. Testes (`AuthTest`): entrar com e-mail em maiúsculas, com o nome, com `@nome` e com `NOME`; nome antigo não entra; senha errada e conta inexistente dão o mesmo 401; suspensa dá 403; o limite conta o identificador normalizado; `email` sozinho continua funcionando.

Web (`frontend`):
1. Campo "E-mail ou nome de usuário" no modo entrar, com `type="text"`, `autocomplete="username"`, `autocapitalize="none"` e `spellcheck="false"`. O cadastro e o "Esqueci a senha" continuam com o campo de e-mail.
2. Envia `login`. Erro: "E-mail, nome de usuário ou senha incorretos."
3. O link de "Esqueci a senha" só leva o texto digitado para o campo de e-mail quando é um e-mail.
4. Os gerenciadores de senha continuam preenchendo, porque `autocomplete="username"` é o padrão para isso.
5. Testes: ponta a ponta entrando com `@nome`; os testes que usam `getByLabel('E-mail')` no login passam a usar o rótulo novo (15 arquivos).

Aceite: entrar com e-mail (em qualquer caixa), com nome e com `@nome`; a mensagem de erro não diz o que estava errado; versões antigas do site continuam entrando.

Ordem: PR da API primeiro, depois o da web.

Status: concluída em 19/12/2026 (PRs 108 e 109).

### Etapa C — Sugerir citação de qualquer lugar (frontend)
- O `SuggestQuoteDialog` ganha a escolha do personagem (o `CharacterPicker` da administração) quando não vem um personagem. Na tela inicial, "Sugerir citação" abre a janela completa: personagem, texto, idioma e spoiler, sem sair da página. Da página do personagem, continua com ele já escolhido.
- Aceite: sugerir pela tela inicial sem trocar de página.

### Etapa D — Aviso de citação aprovada (backend e frontend)
- Notificação nova `QuoteApproved` para quem sugeriu: "Sua citação de {personagem} foi aprovada. Obrigado por ajudar o FaveSpace!", com link para o personagem. Vai para a lista de avisos e, se a pessoa ativou, para o aparelho, num tipo novo das preferências (ligado por padrão).
- Recusa também avisa, com mensagem gentil: "Sua sugestão de citação de {personagem} não entrou desta vez. Obrigado por contribuir — você pode sugerir outras quando quiser." Sem link e sem mostrar o motivo interno. Decidido em 19/12/2026.
- Testes: API (aprovar avisa uma vez; recusar avisa uma vez; repetir a ação não duplica) e o texto na web.

#### Etapas C e D em detalhe (planejadas em 19/12/2026)

Como é hoje (conferido no código):
- Na tela inicial, o cartão da citação (`QuoteCard.vue`) mostra "Sugerida por …", o botão de curtir e um link que cobre o cartão e leva ao personagem. Não há botão de sugerir: tocar no cartão leva ao personagem, e só lá aparece "Sugerir citação".
- `SuggestQuoteDialog.vue` exige `characterId` e `characterName` fixos. A administração já tem um `CharacterPicker` (busca por nome, com foto) que usa a mesma busca pública de personagens.
- `POST /character-quotes/suggest` (`CharacterQuoteController::suggest`): exige `character.view`, até 500 caracteres, 4 idiomas, limite diário por pessoa; entra como `pending`.
- A moderação muda o status em `save()` (`approved`/`rejected`, grava `reviewed_at`). Na aprovação, só confere conquistas; quem sugeriu não é avisado.
- O aviso de desafio sugerido (`ChallengeNotices::reviewed`) é o modelo: `ChallengeNotice` com `approved`/`rejected`, guardado com `social_kind = challenge_suggestion`, mostrado em `NotificationItem.vue` e mandado ao aparelho pelo `PushNotifier`, no tipo `challenges` das preferências.

Etapa C — Sugerir citação de qualquer lugar (só frontend):
1. `SuggestQuoteDialog` passa a aceitar o personagem como opcional. Sem personagem, o primeiro campo é o `CharacterPicker` (reaproveitado da administração); com personagem, mostra o nome e a foto, com "Trocar".
2. Na tela inicial, o cartão da citação ganha um botão "Sugerir citação" no rodapé, acima do link que cobre o cartão (como o curtir). Ele abre a janela completa (personagem, texto, idioma e spoiler) sem sair da página. Sem e-mail confirmado, fica desativado com a dica "Confirme seu e-mail para sugerir", como na página do personagem.
3. O ranking de citações troca "Dá para sugerir novas na página de cada personagem" por um botão que abre a mesma janela.
4. Na página do personagem, continua com ele já escolhido.
5. Testes: Vitest da janela (com e sem personagem; enviar sem personagem mostra o erro no campo) e ponta a ponta (sugerir pela tela inicial, escolher o personagem, enviar, ver a sugestão na fila da administração).

Etapa D — Aviso de citação aprovada ou recusada (backend e frontend):
1. API: notificação nova `QuoteReviewed` (`approved`/`rejected`, `quote_id`, `character_id`), guardada com `social_kind = quote_suggestion`. Avisa só quando a moderação muda o status de uma citação sugerida por alguém (`submitted_by`): de `pending` ou `rejected` para `approved`, ou de `pending` para `rejected`. Editar texto ou idioma não avisa, e repetir o mesmo status não duplica.
2. Textos:
   - Aprovada: "Sua citação de {personagem} foi aprovada. Obrigado por ajudar o FaveSpace!" Tocar leva ao personagem.
   - Recusada: "Sua sugestão de citação de {personagem} não entrou desta vez. Obrigado por contribuir — você pode sugerir outras quando quiser." Sem o motivo interno e sem link.
3. Conta suspensa ou com exclusão pendente não recebe (`User::active()`, como nos desafios). Personagem removido ou adulto: o aviso some da lista, como os outros avisos com referência que deixou de existir (`NotificationVisibility`).
4. Aparelho: tipo novo `quotes` em `PushPreferences::DEFAULTS` (ligado por padrão) e em `PushNotifier`; na web, a opção "Citações sugeridas" em Configurações → Notificações. O aviso respeita "esconder nomes".
5. Web: `NotificationItem.vue` mostra os dois textos, com o ícone de citação.
6. Exportar dados: a lista de avisos exportada já inclui todos os tipos; conferir que o novo aparece com o texto.
7. OpenAPI: tipo novo na lista de avisos e a preferência `quotes`.
8. Testes: API (aprovar avisa uma vez; recusar avisa uma vez; recusada e depois aprovada avisa as duas vezes; editar o texto não avisa; sem `submitted_by` não avisa; suspensa não recebe; preferência desligada não manda ao aparelho) e web (os textos no `NotificationItem` e a opção nova nas preferências).

Entrega: PR da API (etapa D), copiado para a sua pasta assim que estiver pronto e testado; depois o PR da web (C e D). Nada de banco: a notificação usa a tabela de avisos que já existe, sem migration.

Decidido em 19/12/2026: o botão "Sugerir citação" no cartão da tela inicial já vem com o personagem daquela citação escolhido, e dá para trocar. O design da etapa C é mostrado antes do commit.

### Etapa E — Telas de administração (frontend, e uma rota nova na API)
- Um layout comum: cabeçalho compacto, abas da administração, filtros numa linha, listas em tabela no computador e em cartões no celular, ações agrupadas num menu.
- Sinopses: a tela principal edita uma sinopse por vez (buscar o anime ou personagem, idioma, texto), como as citações. O lote em JSON vai para "Importar em lote", numa janela com a prévia que já existe.
- Citações: "Importar em lote" em JSON, com prévia e confirmação, no mesmo formato das sinopses. Rota nova `POST /moderation/character-quotes/import` (prévia e confirmação, até 200 por vez, sem duplicar pelo `seed_key` ou pelo texto do mesmo personagem).
- Desafios (administração): mesma linguagem visual; aprovar e recusar sugestões com o motivo.
- Antes de programar: um protótipo das telas para você aprovar.
- Decidido em 20/12/2026: protótipo aprovado, com o motivo da recusa de desafio.
- **Feita em 20/12/2026 (falta publicar):** API: `QuoteImporter` e a rota `POST /moderation/character-quotes/import` (prévia e confirmação, até 200; o personagem pelo `character_mal_id` ou `character_anilist_id`, só os visíveis no site; repetida pela `seed_key` ou pelo mesmo texto do personagem em qualquer status, sem diferença de maiúsculas; as novas entram aprovadas). Migration `challenges.rejection_reason` (até 300 caracteres): o `PATCH` da moderação o guarda só enquanto o desafio está recusado, aprovar depois apaga, e o aviso da recusa leva o motivo em `data.reason` (texto: "Sua sugestão de desafio {título} não entrou desta vez. Motivo: …"). Web: `AdminHeader` e `AdminTabs` (pílulas com contagem) nos desafios; desafios com tabela no computador, cartões no celular, menu "⋯", janela de criar e editar e a de recusar com motivo. Depois de ver no site (20/12/2026), citações voltaram ao desenho anterior, com "Importar em lote" (`QuoteImportDialog`) e o formulário numa janela; sinopses seguem o mesmo desenho: busca do anime (temporadas marcadas "em português" ou "falta português") ou do personagem, "Editar" abre a janela com o texto de hoje, e a gravação usa a importação com um item; o lote fica em `DescriptionImportDialog`. Equipe ganhou a coluna "O que cada papel faz". Testes: `QuoteImportTest` (3), `ChallengeNoticesTest`, Vitest do aviso e Playwright das três telas.

### Etapa F — Tela de desafios (frontend, e um ajuste na lista da API)
- Página `/desafios` com destaque do desafio da semana, os abertos em cartões com capa dos personagens mais votados, os encerrados com o resultado e "Sugerir desafio" visível. Protótipo antes.
- Decidido em 20/12/2026: protótipo aprovado (destaque com pódio, abertos com filtros Todos / Ainda não votei / Personagens / Casais / Trios, Seus Tops, encerrados com o vencedor e o pódio, cartão de sugerir no fim). A regra do ranking continua: num desafio aberto, quem ainda não votou não vê quem lidera.
- API: a lista `GET /challenges` passa a trazer `leaders` (os três primeiros, com a mesma conta do ranking; nulo enquanto o leitor não pode ver o ranking) e `following_votes` (votos de quem o leitor segue, respeitando a audiência de cada voto). Teste em `ChallengeTest`.

### Etapa G — Feed no computador (frontend)
- Decidido em 19/12/2026: fazer a coluna lateral e avaliar no site. A partir de 1280 px, uma coluna fixa à direita (cerca de 320 px) que acompanha a rolagem, com "Pessoas para seguir" (3 nomes), "Desafios abertos" (até 3, com link) e "Estreias da semana". O feed continua com a largura de leitura de hoje. Abaixo de 1280 px a coluna some e nada muda. Se não ficar bom, a alternativa é cartões mais largos.
- Feita em 20/12/2026, aprovada no site: a coluna aparece a partir de 1280 px e acompanha a rolagem; cada bloco some quando não tem o que mostrar, e o celular nem busca esses dados. As estreias vêm de `GET /api/v1/anime/premieres` (novo): de hoje a seis dias, as cinco mais populares em ordem de data; semana vazia vira "Próximas estreias" (até 60 dias). Só contam datas de dia certo (`start_date_precision = day`, ou, nos importados antes dessa coluna, data fora do dia 1º). A 1280 px o feed fica com cerca de 545 px; a largura de leitura de antes só volta a partir de uns 1500 px.

### Etapa H — Fruits Basket (catálogo)
- A versão de 2001 (Studio Deen, 26 episódios, adapta parte do mangá) e a de 2019 (TMS, três temporadas, adapta tudo) são adaptações diferentes da mesma obra, não continuação uma da outra. Conferir como estão no banco (mesma franquia? em que ordem?) e decidir entre: manter na mesma franquia, marcando a de 2001 como "outra adaptação" fora da ordem de assistir; ou separar em duas franquias ligadas como "relacionadas". Decidido em 19/12/2026: separar em duas franquias, ligadas como relacionadas, porque nota e progresso são de obras diferentes. Primeiro conferir no banco local e escrever um comando de correção idempotente; aplicar na produção só com autorização e backup.

#### Etapa H em detalhe (planejada em 21/12/2026)

**Execução (21/12/2026):** corte e `separate` em `config/franchise_splits.php`; teste `test_fruits_basket_de_2001_e_de_2019_viram_franquias_relacionadas`. No PostgreSQL local, depois do backup `backups/favespace-local-before-fruits-basket-20261221-095418.dump`, a simulação mostrou só os 4 animes de 2019 mudando; aplicado, a de 2001 ficou na franquia 16829 e as de 2019 foram para a 24275 ("Fruits Basket: 1st Season"), ligadas como `related`. Um segundo recálculo não muda nada, e a biblioteca do dono continua com 100 entradas. Falta a produção (H3).

Como está no banco local (conferido em 21/12/2026, só leitura): uma franquia só, "Fruits Basket" (id 16829), com 5 animes. A de 2001 (AniList 120, 26 episódios) é a representante. A de 2019 (1st Season, 105334), a 2nd Season (111762), The Final (124194) e o filme prelude (136192, 2022) vêm em sequência. A única ponte entre as duas versões é `ALTERNATIVE` entre 120 e 105334. No banco local ninguém tem entrada nessa franquia.

Não precisa de comando novo: o mecanismo de 08/12/2026 já faz isso de forma idempotente. O `anime:rebuild-franchises` ignora os pares de `config/franchise_splits.php` (`cuts`), falha sem gravar se um par de `separate` continuar junto, e tem `--dry-run`. A ligação cortada continua em `anime_relations` e vira "franquia relacionada" (`ALTERNATIVE` aparece como `related`).

H1 — Configuração (API, `backend`):
- `cuts`: `[120, 105334, 'Fruits Basket (2001) ↔ Fruits Basket: 1st Season (2019)']`.
- `separate`: `[120, 105334, 'Fruits Basket (2001) × Fruits Basket (2019)']`, para uma relação nova não juntar de novo.
- Resultado esperado: a de 2001 fica na franquia 16829 (é a representante, então mantém o id), e a de 2019, a 2nd Season, The Final e o prelude vão para uma franquia nova. A página de cada uma mostra a outra em "Franquias relacionadas".
- Teste Feature no molde dos cortes de 08/12/2026: as duas versões terminam em franquias diferentes e ligadas como `related`; quem tem só temporadas de 2019 registradas leva a entrada inteira (nota, status e resenha) para a franquia nova; um segundo recálculo não muda nada.

H2 — Banco local (operação separada, com backup):
- Backup com `pg_dump`, `--dry-run` e conferência de que só Fruits Basket muda; então o recálculo de verdade e a conferência: 2 franquias, a biblioteca do dono com 100 entradas.

H3 — Produção (só com autorização e backup; o deploy não roda o recálculo):
- Depois do deploy com a configuração nova: backup, `php artisan anime:rebuild-franchises --dry-run` no servidor, e conferir no relatório que só Fruits Basket muda. Se o catálogo de produção tiver relações que o local não tem, o relatório mostra outras mudanças, e aí paramos para revisar.
- Antes, contar (só leitura) as entradas na franquia "Fruits Basket" e quantas têm temporadas de cada versão, para saber o que muda para cada pessoa.
- Então o recálculo de verdade, e conferir de novo.

O que acontece com quem já tem entrada (regras de 08/12/2026):
- Só temporadas de 2019 registradas: a entrada inteira muda para a franquia nova, com nota, status e resenha.
- Temporadas das duas versões: a nota, o status e a resenha ficam na de 2001; as temporadas de 2019 vão para uma entrada nova na franquia nova, sem nota.
- Sem nenhuma temporada registrada (só nota da franquia): a entrada segue a parte mais popular (regra de 08/12/2026, `test_entrada_sem_registro_por_temporada_segue_a_parte_mais_popular`). No AniList, a 1st Season de 2019 tem popularidade 315.235 e a de 2001, 100.531: essas entradas vão para a de 2019, com nota, status e resenha.

Plano aprovado em 21/12/2026. Corrigido no mesmo dia: o texto aprovado dizia que a entrada sem temporadas registradas ficava na de 2001; a regra existente a leva para a parte mais popular, a de 2019, que era a alternativa proposta. Antes de aplicar em produção, contar quantas entradas há em cada caso.

### Etapa I — Telas de login com ilustrações, para decidir (frontend)
- Montar as três versões com ilustração atrás de uma escolha em Configurações → Aplicativo, como a cor da marca, para você e quem estiver testando compararem no site de verdade. Depois da decisão, fica uma só e a escolha sai.
- Ilustrações: baixar do laboratório (`favespace-login-lab…chatgpt.site`), autorizado em 19/12/2026. Ficam numa pasta própria, conferidas como imagem antes de usar, e convertidas para WebP leve. Sem imagens de terceiros.

### Etapa J — Apelidos dos personagens (API e web)
Feita em 21/12/2026: API (migration `2026_12_29_100000_add_nickname_origin_and_hidden`, permissão `character.nicknames.manage`, rotas da equipe, `nicknames` e `matched_nickname`) e web (página do personagem, buscas, aba Apelidos). Migration aplicada no banco local depois do backup `favespace-local-before-nicknames-20261221-091649.dump`; em produção o deploy aplica a migration e o `RolesAndPermissionsSeeder`.
Pedido em 21/12/2026. Já feito antes desta etapa: a busca acha pelo apelido e, na ordem, o apelido conta como nome quando o texto é uma palavra inteira dele ("deku" traz o Izuku Midoriya em 1º).

Como está hoje (conferido no banco local em 21/12/2026):
- 46.546 apelidos em 33.598 personagens, vindos da importação (Jikan e AniList). Até 22 num personagem; 2 repetidos no mesmo personagem.
- 4.420 trazem o nome japonês entre parênteses: "Deku (デク)", "8 Man (エイトマン)".
- Faltam apelidos conhecidos, e a importação só acrescenta (`firstOrCreate`): um apelido apagado à mão voltaria na próxima importação.
- Nenhuma tela mostra o apelido; quem busca "Charizard" vê "Lizardon" sem saber por quê.

Objetivo: mostrar o apelido na página do personagem e nas buscas, e a equipe poder acrescentar e tirar apelidos sem que a importação desfaça.

J1 — API, dados (migration nova; aplicar no banco local só com backup e autorização):
- `character_nicknames.origin` (`provider` ou `staff`, padrão `provider`) e `hidden_at` (nulo).
- Apagar um apelido da importação só o esconde (`hidden_at`); a importação não recria nem reexibe um escondido. Apagar um apelido da equipe apaga de vez.
- Escondidos não contam na busca nem aparecem.
- Repetidos (mesmo personagem, mesma grafia sem diferença de maiúsculas) viram um só na migration.

J2 — API, leitura:
- Página do personagem (`GET /character/{id}`): `nicknames`, lista de textos visíveis, na ordem de cadastro.
- Buscas de personagem com `q` (catálogo, `/character/search`, seletor de personagem): `matched_nickname` quando o nome não tem o texto mas um apelido tem (o de palavra inteira primeiro; senão o primeiro que contém o texto). Nulo nos outros casos.
- Para mostrar, o apelido sai sem o trecho final entre parênteses só com escrita japonesa: "Deku (デク)" vira "Deku". O texto guardado não muda.

J3 — API, equipe:
- Permissão nova `character.nicknames.manage`, para admin e editor (o moderador não mexe no catálogo).
- `GET /moderation/characters/{id}/nicknames` (todos, com `origin` e `hidden`), `POST` (`nickname`, até 100 letras, sem repetir; a mesma grafia escondida volta a aparecer) e `DELETE /moderation/character-nicknames/{id}` (esconde ou apaga, como em J1); `POST /moderation/character-nicknames/{id}/restore` reexibe um escondido.
- OpenAPI e testes: a importação não desfaz o que a equipe fez; escondido some da busca; sem permissão dá 403.

J4 — Web:
- Página do personagem: abaixo do nome, "Também conhecido como Deku, …", até cinco e "+N" que abre o resto.
- Resultados de busca (seletor de personagem dos desafios, citações e coleções; Explorar; Personagens): com `matched_nickname`, a linha de baixo mostra "conhecido como Charizard" no lugar do anime.
- Aba "Apelidos" na administração, no padrão de Citações e Sinopses (decidido em 21/12/2026): escolher o personagem, ver a lista (da importação ou da equipe), tirar e mostrar de novo; "Novo apelido" abre a janela de acrescentar.
- Na página do personagem, quem tem a permissão vê um link discreto "Editar apelidos", que abre a aba com o personagem já escolhido.
- Vitest para o texto mostrado; e2e: a equipe acrescenta "Deku", a busca mostra "conhecido como Deku", tirar um da importação não volta depois de importar de novo.

Aceite: buscar "charizard" mostra "Lizardon · conhecido como Charizard"; a página do Izuku mostra "Também conhecido como Deku"; a equipe acrescenta e tira apelidos, e uma nova importação não desfaz.

Decidido em 21/12/2026: o japonês entre parênteses sai só na tela; admin e editor editam (o moderador não); sugestão de apelido por quem usa o site fica para depois.

### Ordem e entrega
- A (web) → B (API, web) → C e D (API, web) → I (web) → E (protótipo, API, web) → F e G (protótipo, web) → H (investigação e decisão). Depois, as etapas 4 a 6 do plano anterior.

### Decisões pendentes
- Ordem confirmada em 19/12/2026.

## Correções da análise geral — plano de 23/12/2026

Origem: análise de todo o projeto feita em 23/12/2026. Etapas 1, 2 e 3 implementadas. Só a etapa 2 tem migration (`users.favorites_visibility`); nenhuma mexe no `.env`.

### Como é hoje (conferido no código)
- `User::defaultContentVisibility()` devolve `private` para quem nunca escolheu, e a janela de primeiro acesso não pergunta. Coleções e desafios, para a mesma conta, começam em `public`.
- `GET /me/favorites/texts` e `GET /me/favorites/catalog` existem, mas nenhuma tela lista o resultado (o site só usa o total do segundo). O primeiro devolve o texto sem autor, anime nem link.
- No perfil, "Animes favoritos" e "Personagens favoritos" são os de maior nota. O coração é outra coisa.
- `ChallengesAdminPage` é a única a usar `AdminHeader` e `AdminTabs`; as outras telas da equipe usam `PageHero` e `AppTabs`.
- Sem login e sem `Accept: application/json`, a API procura uma rota `login` que não existe e responde 500.

### Etapa 1 — Ajustes de tela (web)
- Coleções: espaço no fim da página. Coleções e Explorar: tirar a linha repetida abaixo das abas.
- Administração: Desafios passa a usar `PageHero` e `AppTabs`; `AdminHeader` e `AdminTabs` saem. No celular, o menu da equipe rola até a aba atual.
- Página do personagem no celular: botão principal, coração e três pontinhos na mesma linha.
- Texto de 10 px vira 12 px na tier list, nas conquistas e na retrospectiva.
- Termos e Privacidade: um link só no logo. "Não encontramos este conteúdo" ganha título principal.

Arquivos: `CollectionsPage`, `ExplorePage`, `ChallengesAdminPage`, `AdminNav`, `CharacterPage`, `TierListPage`, `AchievementBadges`, `RecapPage`, `LegalLayout`, `AsyncState`, `components/admin`.
Aceite: medidas repetidas nas 32 telas (celular e computador, claro e escuro) sem os problemas acima. Testes: e2e de desafios, termos, configurações e tier list.

### Etapa 2 — Favoritos como coleção automática (API e web)
- Aprovado depois do protótipo: cartão fixo em Coleções > Minhas e no próprio perfil, com os números e as capas de `GET /me/favorites`.
- Privacidade e compartilhar (pedido depois do primeiro resultado): `favorites_visibility` começa em "só eu", `GET /users/{user}/favorites` e a página `/perfil/:id/favoritos` para os outros, anexo `favorites` no chat. Compartilhar é o `ShareDialog` dos animes e personagens. Resenhas salvas ficam sempre só com o dono.
- Coleções abre em "Minhas".
- `/colecoes/favoritos`, a da própria pessoa, com as abas Animes, Personagens e Resenhas. Dá para tirar o item ali mesmo.
- Entradas: o número de favoritos na Home, o próprio perfil e o aviso "Resenha salva nos seus favoritos", com "Ver".
- Na Home e no perfil, as vitrines por nota passam a se chamar "Animes mais bem avaliados" e "Personagens mais bem avaliados". O coração fica como único sentido de "favorito" nas telas de anime e personagem.
- API: `SavedTextResource` ganha autor, nome e capa da obra e o necessário para o link; `type` aceita as resenhas num filtro só. Regras de acesso iguais às atuais: o que deixou de ser visível não aparece. Spoiler e resenha escondida seguem com o aviso.

Arquivos: `FavoriteController`, `SavedTextResource`, `openapi.json`, `FavoriteApiTest`; `FavoritesPage`, `FavoritesCard` e `SavedReviewCard` (novas), rota, `api/index.ts`, `ProfilePage`, `HomePage`, `ReviewActions`.
Aceite: salvar uma resenha, achar em Favoritos, abrir e remover. Testes: API (audiência, bloqueio, suspensão, paginação, número de consultas) em SQLite e PostgreSQL; e2e do caminho completo.

### Etapa 3 — Escolher quem vê, no primeiro acesso (API e web)
- Janela de primeiro acesso com um quarto passo, "Privacidade": Todo mundo, Amigos ou Só eu, com uma frase explicando cada um. Nada vem marcado, e "Concluir" espera a escolha.
- A escolha vale antes de os animes serem criados, no mesmo pedido, para já nascerem com ela.
- "Pular por agora" mantém "Só eu": `default_visibility` fica nulo, e a tela inicial oferece a escolha depois.
- Quem já tem conta e nunca escolheu vê um cartão na Home, uma vez, com a mesma pergunta. Aplicar ao que já existe é uma caixa separada, desmarcada. Nada muda sem a pessoa escolher.
- Coleções e desafios passam a seguir a mesma escolha, que a API já respeita quando existe. Para quem não escolheu, continuam como hoje.

Arquivos: `OnboardingController`, `openapi.json`, `OnboardingTest`; `OnboardingDialog`, `onboardingDraft`, `PrivacyChoiceCard` (Home), `AudienceOptions` (também em Configurações), `lib/privacy.ts`. Se a pessoa já escolheu vem de `default_visibility` em `GET /user`, sem pedido a mais.
Aceite: conta nova que escolhe "Todo mundo" aparece no feed de outra pessoa; quem pula não expõe nada. Testes: API nos dois bancos, incluindo perfil privado; Vitest do rascunho; e2e de conta nova e conta antiga.

### Etapa 4 — Barra de atalhos no celular (protótipo e web)
- Barra fixa embaixo, até 1023 px: Home, Explorar, Biblioteca, Feed e Mensagens, com o número de não lidas. O menu ☰ continua com o resto.
- Some na conversa aberta e com o teclado aberto, respeita a área segura do iPhone e não cobre botões fixos, avisos nem o rodapé.
- Protótipo antes do código, para aprovar o visual.

Arquivos: componente novo em `components/layout`, `AppShell`, `navigation.ts`, posição de `ToastRegion` e dos botões fixos.
Aceite: os cinco destinos a um toque em qualquer tela do celular; nada coberto em 320 e 390 px. Testes: e2e no celular.

### Etapa 5 — Limpeza (API e documentação)
- Sem login, a API responde 401 mesmo sem `Accept`.
- Tirar das rotas de anime e personagem o `->middleware()` que não tem efeito, sem mudar quem acessa, com teste das permissões.
- Remover o que não tem uso: `AnimeCollection`, `ImportCatalog`, `feedApi.list` e `characterApi.mySuggestions`. `CharacterService::importCharacters` fica: `npm run preview:import` depende dele.
- Atualizar `PROJECT_STATUS.md`; corrigir "repositório privado" no README do Ansible e o exemplo com um usuário institucional real em `apps/web/DEPLOYMENT.md`.
- Vídeos, pastas de favoritos e outras rotas sem tela ficam: remover é decisão à parte.

Aceite: a mesma chamada que hoje dá 500 responde 401; suíte completa verde.

### Ordem e entrega
- 1 → 2 → 3 → 4 → 5. Cada etapa é mostrada antes do commit. Nas que têm API, a PR dela entra primeiro e a da web depois.

### Fora deste plano, com plano próprio
- Pedido de autorização ao AniList, que depende do dono do projeto, e troca da fonte do catálogo.
- Proteção da `main` e alertas de dependências no GitHub.
- Login em duas etapas para a equipe e aviso de erros em produção.
- Páginas públicas, jogo diário, importação de listas, sinopses em português e novo teste de carga.

### Decisões pendentes
- Etapa 3: feita com nada marcado.
- Etapa 4: feita com Mensagens como quinto atalho. O topo continua com o botão de tema, sem foto de perfil.
