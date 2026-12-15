# Estado do projeto — 03/12/2026

Retrato das refs inspecionadas. `main`, `backend` e `frontend` apontam para `dc0ba36`, merge da PR #6 (web) depois da PR #14 (API), ambas com merge commit e CI verde. `apps/api` e `apps/web` estão iguais nas três branches; trabalhos novos partem daí. A web mantém o revert `ac19c41`, que desfez as correções de interface de `046147b`…`73dcaa1` (layout do hero, efeitos das capas e carrossel de favoritos) e preservou a infraestrutura Playwright de `4534b4b`. Há worktree separada `codex/frontend-html-rebuild` com alterações não commitadas e um frontend anterior; confira a branch antes de usar seus arquivos.

**CI e dependências.** Os workflows `API` e `Web` rodam em `main`, `backend` e `frontend`, com auditoria de dependências (`composer audit`, `npm audit --audit-level=high`) e Dependabot semanal. O `composer.lock` usa Laravel 13.45 e Symfony 8.2, sem alertas. `.gitattributes` na raiz fixa LF em todos os sistemas. A imagem Docker da API copia seeders por nome: um seeder novo chamado pelo `DatabaseSeeder` precisa entrar na lista `COPY` do `apps/api/Dockerfile`, senão o smoke "Docker staging" falha.

## Implementado e integrado na main

- **API:** contas, e-mail e privacidade; importação, catálogo e filtros; bibliotecas de franquias, temporadas e personagens com tiers e reviews versionadas; imagens de personagens e gêneros na biblioteca; anime aleatório com imagem cadastrada; citações e moderação; feed, follows, favoritos, notificações, bloqueio e auditoria.
- **Funcionalidades sociais (API e web):** notificações com contador e, para quem ativa, no aparelho, curtidas e comentários em reviews, privacidade padrão, sugestões de follow, compatibilidade de gostos, desafios e ranking com imagem para compartilhar, tier list pública, citações da comunidade, temporada entre seguidos, conquistas, coleções temáticas e retrospectiva com datas de acompanhamento.

## Pendências e próximos passos

1. Conferir o estado real das migrations por ambiente. O usuário informou ter aplicado migrations anteriores; as das funcionalidades sociais não foram aplicadas em banco da aplicação pela integração. Usar o procedimento de backup, parada de escritores e migração separada.
2. Testar a release integrada em homologação pelo proxy, com worker e Mailpit. O smoke Docker do CI passa em `dc0ba36`. Estado atual da VM e entrega de e-mail pela internet não foram verificados nesta revisão.
3. Antes de publicar, decidir a fonte de catálogo autorizada e configurar infraestrutura pública e provedor de e-mail. App móvel, acesso externo e expansão além de anime seguem planejados.

[PLANS.md](../apps/api/PLANS.md) guarda aceite e validações históricas. Em caso de divergência, prevalecem código, contratos e migrations da branch em uso.
