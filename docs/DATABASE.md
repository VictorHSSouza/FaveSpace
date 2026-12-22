# Banco de dados

Migrations são a fonte do esquema, incluindo os CHECKs e triggers. PostgreSQL é o banco da aplicação. SQLite em memória cobre testes rápidos. Para migrations de integridade, valide ambos em bancos isolados e confira conversão com dados existentes.

| Área | Relações e invariantes |
| --- | --- |
| Catálogo | Franquia agrupa animes e tem representante. Anime ↔ personagem é muitos-para-muitos; o papel pertence a esse vínculo, pois varia por obra. IDs do provider são associados à fonte e diferem dos IDs internos. |
| Biblioteca e tiers | Lista de franquia possui entradas de temporadas; coleção de personagens é única por usuário/personagem. Escala é por proprietário/categoria. Respeite proprietário, categoria e revisão da escala ao escrever; serialize alterações concorrentes. |
| Reviews | Uma publicação estável por entrada aponta para a versão atual. Preserve IDs de versões e referências sociais, inclusive quando uma versão sair da posição atual. |
| Interações e moderação | FKs explícitas e CHECKs garantem o alvo permitido; unicidade impede reações duplicadas. Filhos da review são removidos em cascata. Denúncias usam referências anuláveis e identidade histórica separada, sem cópia automática do texto. Notificações sociais usam referências explícitas para consultas; `notifiable` do Laravel e relacionamento do Sanctum permanecem polimórficos. |
| Relacionamentos | `follows` contém só vínculos efetivos; `follow_requests` guarda pedidos pendentes. `follows.notify_activity` é o sininho de quem segue, e `activity_notified_at`, o último aviso dele. Amigos próximos dependem do follow efetivo e saem em cascata. |
| Nome de usuário | `users.username` é obrigatório, fica em minúsculas e é único; a migration que o tornou obrigatório recusa rodar enquanto houver conta sem um; `username_changed_at` é a última troca. `username_holds` guarda os nomes deixados, para o dono, até `held_until`. |
| Resenhas escondidas | `hidden_review_franchises` guarda, por pessoa, as franquias cujas resenhas ficam atrás de um aviso. Unir franquias leva a escolha para a que ficou. |
| Avisos | `notifications.collection_id` liga o aviso à coleção seguida; `collection_follows.notified_at` é o último aviso dela para cada pessoa. `notifications.challenge_id` liga o aviso ao desafio; em `challenges`, `announced_at`, `reminded_at` e `results_notified_at` marcam o aviso de desafio novo, de falta um dia e de resultado, já enviados. |
| Favoritos | `catalog_favorites` aponta para exatamente um alvo: anime, franquia, lista ou personagem. Favoritos de catálogo e salvamentos de reviews/comentários são dados distintos. Pastas privadas organizam favoritos de listas; apagar pasta mantém o favorito. |
| Importação | `import_runs.id` identifica a execução. A identidade do anime/personagem no provider é outro dado. Filas de importação e registros de execução não são o catálogo. |

Adicione migrations novas para mudanças de esquema. Preserve dados, índices, FKs e triggers especialmente em reconstruções SQLite. Recuse reversão que descartaria dados novos. Use seeders operacionais separados das fixtures.
