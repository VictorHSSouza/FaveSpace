# FaveSpace

- Comece por `git status` e `git worktree list`. Preserve alterações locais. API em `backend`, interface em `frontend`, integração em `main` por PR com merge commit após os checks. Mantenha as três branches permanentes e sincronize as de desenvolvimento após integrar. Um push sozinho não integra a main.
- Siga os padrões da área, reaproveite componentes e regras de domínio. Para API, leia [apps/api/AGENTS.md](apps/api/AGENTS.md). Mantenha contrato OpenAPI e testes pertinentes alinhados. Use bancos isolados nos testes.
- Para mudanças grandes, registre etapas independentes com objetivo, arquivos, aceite, testes e decisões pendentes. Use [PLANS.md](apps/api/PLANS.md) para planos da API. Um pedido de plano autoriza planejamento, não implementação.
- Nunca versione segredos. Aplicação de migrations em banco da aplicação é uma operação separada, com backup e coordenação de escritores/workers.

| Tarefa | Consulte |
| --- | --- |
| Organização, integração e ambiente | [Arquitetura](docs/ARCHITECTURE.md) |
| Interface e identidade visual | [Design](docs/DESIGN.md) |
| Persistência e migrations | [Banco](docs/DATABASE.md) |
| Retomar trabalho ou preparar entrega | [Estado](docs/PROJECT_STATUS.md) |
| Mudar regra de produto ou contrato | [Decisões](docs/DECISIONS.md) |
