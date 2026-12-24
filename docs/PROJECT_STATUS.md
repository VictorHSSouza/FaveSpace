# Estado do projeto — 24/12/2026

O FaveSpace está em produção em <https://favespace.com.br>. `main`, `backend` e `frontend` são sincronizadas depois de cada merge; trabalhos novos partem daí. Para o estado exato, use `git log` e `git worktree list`. Há uma worktree separada, `codex/frontend-html-rebuild`, com alterações não commitadas e um frontend anterior; confira a branch antes de usar seus arquivos.

**CI e dependências.** Os workflows `API` e `Web` rodam em `main`, `backend` e `frontend`, com auditoria de dependências (`composer audit`, `npm audit --audit-level=high`) e Dependabot semanal. `.gitattributes` na raiz fixa LF em todos os sistemas. A imagem Docker da API copia seeders por nome: um seeder novo chamado pelo `DatabaseSeeder` precisa entrar na lista `COPY` do `apps/api/Dockerfile`, senão o smoke "Docker staging" falha.

**Publicação.** O dono do projeto roda o [playbook](../deploy/ansible/README.md) no servidor, depois do merge na `main`. Merge não publica sozinho.

## Implementado e integrado na main

- **Conta:** entrar com e-mail, nome de usuário ou Google; e-mail confirmado para usar o site; foto de perfil; privacidade; termos; baixar os dados e excluir a conta.
- **Catálogo e biblioteca:** importação, franquias, filtros e busca por relevância; listas de franquias, temporadas e personagens com nota, tier e resenhas versionadas; favoritos como coleção automática; apelidos de personagens e citações.
- **Social:** feed "Para você" e "Seguindo", follows, amigos próximos, mensagens em tempo real, notificações no site e no aparelho, desafios, coleções, conquistas, tier list pública, resumo da semana e retrospectiva.
- **Equipe:** papéis de administrador e moderador, fila de denúncias, acessos das contas, citações, sinopses e desafios.
- **Celular:** barra de atalhos com Home, Explorar, Biblioteca, Feed e Mensagens.

## Pendências e próximos passos

1. Autorização do AniList para uso público, que depende do dono do projeto. Sem ela, a produção usa só o catálogo que está no banco.
2. Proteção da `main` e alertas de dependências no GitHub.
3. Login em duas etapas para a equipe e aviso de erros em produção.
4. Sem data: páginas públicas, jogo diário, importação de listas, sinopses em português e teste de carga fora da produção.

[PLANS.md](../apps/api/PLANS.md) guarda aceite e validações históricas. Em caso de divergência, prevalecem código, contratos e migrations da branch em uso.
