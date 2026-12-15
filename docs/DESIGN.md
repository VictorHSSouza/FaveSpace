# Design

Referência desta sessão: frontend baseado no protótipo HTML e já levado à branch `frontend`. Para editar, consulte os tokens em `apps/web/src/styles/app.css` e os componentes da branch ativa. A worktree de redesign tem documentação própria e pode divergir.

- Identidade FaveSpace com superfícies neutras, destaque verde-lima e temas claro/escuro. Use tokens semânticos de fundo, texto, borda e ação. Capas e retratos dão identidade ao catálogo. Trate imagem ausente, carregamento e movimento reduzido.
- **Marca.** O símbolo é um F feito das fileiras de uma tier list, com o último item em verde-lima. Símbolo e letras são vetores em `apps/web/src/lib/brand.ts`: use `BrandLogo` nas telas e `drawBrand` nas imagens geradas, nunca o nome escrito com a fonte do aparelho. Sobre o verde-lima, o símbolo é todo preto. O ícone da aba, os do aplicativo (`public/icons`), o da página "Sem conexão" e o dos e-mails são o mesmo desenho: mudou um, mude todos.
- Reutilize `AppShell`, navegação, cards, editores e diálogos existentes. Home destaca a biblioteca e descoberta; feed fica como espaço social. As visualizações compacta, diário e avaliações usam a mesma coleção e controles da biblioteca.
- Preserve navegação semântica, teclado, foco e contraste. Controles de ação ficam separados dos links dos cards. Mostre estados vazios, falhas e carregamento. Spoilers ficam ocultos até ação explícita.
- Diferencie nota pessoal da nota do catálogo. Exiba somente metadados disponíveis e a versão atual acessível da review. A tela deve respeitar a privacidade decidida pela API.
