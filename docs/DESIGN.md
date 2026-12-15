# Design

Referência desta sessão: frontend baseado no protótipo HTML e já levado à branch `frontend`. Para editar, consulte os tokens em `apps/web/src/styles/app.css` e os componentes da branch ativa. A worktree de redesign tem documentação própria e pode divergir.

- Identidade FaveSpace com superfícies neutras, destaque verde-lima e temas claro/escuro. Use tokens semânticos de fundo, texto, borda e ação. Capas e retratos dão identidade ao catálogo. Trate imagem ausente, carregamento e movimento reduzido.
- **Marca.** O símbolo é um F feito das fileiras de uma tier list, com o último item em verde-lima. Símbolo e letras são vetores em `apps/web/src/lib/brand.ts`: use `BrandLogo` nas telas e `drawBrand` nas imagens geradas, nunca o nome escrito com a fonte do aparelho. Sobre o verde-lima, o símbolo é todo preto. O ícone da aba, os do aplicativo (`public/icons`), o da página "Sem conexão" e o dos e-mails são o mesmo desenho: mudou um, mude todos.
- Reutilize `AppShell`, navegação, cards, editores e diálogos existentes. Home destaca a biblioteca e descoberta; feed fica como espaço social. As visualizações compacta, diário e avaliações usam a mesma coleção e controles da biblioteca.
- Preserve navegação semântica, teclado, foco e contraste. Controles de ação ficam separados dos links dos cards. Mostre estados vazios, falhas e carregamento. Spoilers ficam ocultos até ação explícita.
- Diferencie nota pessoal da nota do catálogo. Exiba somente metadados disponíveis e a versão atual acessível da resenha. A tela deve respeitar a privacidade decidida pela API.
- **Textos.** Na tela, use sempre o mesmo nome: Minha biblioteca, Tier list, resenha, episódio. Só a primeira palavra leva maiúscula. Notas usam `formatScore` (uma casa e vírgula: 8,5), contagens usam `plural`, formatos usam `animeTypeLabel`. Sem nota, escreva “Sem nota” ou não mostre nada, nunca “★ —”.
- **Falhas.** `AsyncState` cobre carregamento, erro e vazio. Conteúdo que não existe ou não é visível ganha explicação e caminho de volta; “Tentar novamente” é só para falha que pode passar. Nenhum bloco some calado quando a API falha, salvo os que são extras da página.
- **Leitura e toque.** Contraste mínimo de 4,5:1 (3:1 em texto grande). Link ou botão só de texto leva a classe `tap`, que aumenta a área de toque no celular sem mudar o layout. No celular, título quebra em duas linhas antes de ser cortado.
- O atalho de mensagens fechado cabe na margem da página e não cobre controles. A Home de quem ainda não tem animes convida a começar e não anuncia retrospectiva.
