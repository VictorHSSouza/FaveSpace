# Estado do projeto — 02/12/2026

Retrato das refs inspecionadas. `frontend` em `ac19c41` reverte as correções de interface feitas em `046147b`…`73dcaa1` (layout do hero, efeitos das capas e carrossel de favoritos), mantendo só a infraestrutura Playwright de `4534b4b`. `origin/main` em `8dc3147` registra o merge da PR #13 (citações paginadas e aleatórias); `main` local está atrás. As entregas posteriores nessas branches precisam de integração. A cópia de `apps/api` na branch `frontend` está em `c0499ad`, anterior às APIs sociais; o CI da web testa contra ela até a integração. Há worktree separada `codex/frontend-html-rebuild` com alterações não commitadas e um frontend anterior; confira a branch antes de usar seus arquivos.

**CI e dependências.** Os workflows `API` e `Web` rodam em `main`, `backend` e `frontend`, com auditoria de dependências (`composer audit`, `npm audit --audit-level=high`) e Dependabot semanal. O `composer.lock` da `backend` foi atualizado para Laravel 13.45 e Symfony 8.2 para zerar os alertas. `.gitattributes` na raiz fixa LF em todos os sistemas.

## Implementado nas branches de desenvolvimento

- **API:** contas, e-mail e privacidade; importação, catálogo e filtros; bibliotecas de franquias, temporadas e personagens com tiers e reviews versionadas; imagens de personagens e gêneros na biblioteca; anime aleatório com imagem cadastrada; citações e moderação; feed, follows, favoritos, notificações, bloqueio e auditoria.
- **Entregas posteriores:** sugestões de follow, compatibilidade de gostos, desafios e ranking, compartilhamento de tiers, citações da comunidade, temporada entre seguidos, conquistas, coleções temáticas e retrospectiva com datas de acompanhamento. Há commits correspondentes na web para os principais fluxos sociais e a retrospectiva. Confira os contratos ativos antes de assumir paridade de telas.

## Pendências e próximos passos

1. Revisar a divergência com a main, integrar por PR e sincronizar as branches permanentes. Validar os fluxos recentes em conjunto com a web e rodar CI de ambas.
2. Conferir o estado real das migrations por ambiente. O usuário informou ter aplicado migrations anteriores; a execução das mais novas em um banco da aplicação precisa ser verificada. Usar o procedimento de backup, parada de escritores e migração separada.
3. Testar a release integrada em homologação pelo proxy, com worker e Mailpit. A homologação foi validada em Docker isolado em entregas anteriores. Estado atual da VM e entrega de e-mail pela internet não foram verificados nesta revisão.
4. Antes de publicar, decidir a fonte de catálogo autorizada e configurar infraestrutura pública e provedor de e-mail. App móvel, acesso externo e expansão além de anime seguem planejados.

[PLANS.md](../apps/api/PLANS.md) guarda aceite e validações históricas. Em caso de divergência, prevalecem código, contratos e migrations da branch em uso.
