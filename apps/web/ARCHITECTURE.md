# Organização do frontend

Vue 3, TypeScript, Vue Router, TanStack Query, Axios, Tailwind 4 e Lucide. Capacitor permanece uma integração futura; Ionic não é uma dependência. Os três HTMLs de referência orientam a composição visual. Seu `app.js` e seus dados fictícios não fazem parte da aplicação.

## Responsabilidades

| Local                                      | Responsabilidade                                                                       |
| ------------------------------------------ | -------------------------------------------------------------------------------------- |
| `src/app`, `src/layouts`                   | Inicialização, rotas, sessão expirada, lateral, cabeçalho, gaveta e rodapé.            |
| `src/features/<área>/*.vue`                | Compor telas e apresentar estados; componentes menores recebem modelos e emitem ações. |
| `src/features/<área>/queries.ts`           | Consultas, chaves, condições de acesso, paginação e cancelamento.                      |
| `src/features/<área>/api.ts`               | Endpoints e parâmetros por meio do transporte compartilhado.                           |
| `src/features/<área>/use*.ts`              | Coordenar formulário, ação, conflito, cooldown e invalidação.                          |
| `src/features/<área>/types.ts`             | Contratos de cada funcionalidade.                                                      |
| `presentation.ts`, `library.ts`, `form.ts` | Normalização e regras puras, fora dos templates.                                       |
| `src/components/ui`                        | Botões, campos, abas, menu, diálogo, estados e imagens.                                |
| `src/components/work`                      | Cabeçalho da obra, capa com contexto, experiência pessoal e trecho da review.          |
| `src/types`                                | Identidade, audiências, paginação e modelo de apresentação `WorkView`.                 |
| `src/lib`                                  | HTTP, cache, preferências, filtros de URL, cooldown e mensagens.                       |

Criar apenas os módulos necessários. `types/api.ts` mantém reexports de compatibilidade; código novo importa do proprietário do contrato. `VisibilitySelect` pertence a perfis porque suas opções dependem da privacidade do proprietário.

Leitura: **página → consulta → API da funcionalidade → HTTP**. Escrita: **evento → composable de ação → API → invalidação**. O lint impede consultas TanStack e transporte/API diretamente nos componentes Vue. Páginas não conhecem Axios.

O estado remoto fica no QueryClient compartilhado. `invalidateAfter` centraliza os efeitos das operações. Mudanças de relacionamento ou privacidade cancelam consultas e descartam conteúdo com `resetSocialCache`. Não criar um cache paralelo nem outra instância de QueryClient.

## Rotas e apresentação

- `/inicio`: home pessoal. Duas consultas de lista obtêm total global, maior nota e quantidade de notas 10 pelos metadados da API. Uma consulta de favoritos fornece total e capas acessíveis. A coleção pessoal de personagens acrescenta uma quarta consulta fixa, sem busca por item.
- `/atividades`: feed social preservado, com paginação explícita, deduplicação e atualização ao retornar, sem polling.
- `/minha-lista`: uma coleção paginada de franquias e suas temporadas, com os modos compacto, diário e avaliações. Todos usam os mesmos resultados, filtros, ordenação e editor; trocar a visualização não consulta a API.
- Detalhes de catálogo e lista compartilham `WorkHeader`, `PersonalExperience`, `ReviewExcerpt` e `WorkContent`. A entrada própria é consultada por franquia em cache, para distinguir Adicionar/Editar. Avaliações de outro usuário são identificadas separadamente.

`workView` prefere título inglês, preserva o original quando diferente e normaliza capa, nota do catálogo e metadados disponíveis. Ausência de campo não produz informação inventada. Nota pessoal e nota do catálogo são campos distintos. O diário usa somente a review marcada `is_current`; nunca promove uma versão antiga quando a atual estiver inacessível.

A biblioteca usa uma lista semântica com Grid. Cada entrada tem um RouterLink nativo para seus detalhes; menu e link de review são irmãos. Não implementar clique da linha com `window.open`, um botão envolvendo links ou handlers que imitem Ctrl/clique do meio. Os comportamentos nativos de navegação e nova aba são preservados.

## Preferências, filtros e interação

Somente três preferências são persistidas:

| Chave                            | Conteúdo                                                   |
| -------------------------------- | ---------------------------------------------------------- |
| `favespace.appearance`           | `auto`, `light` ou `dark`, preservando o formato anterior. |
| `favespace.navigation.collapsed` | Booleano JSON para a lateral desktop.                      |
| `favespace.library.view`         | `compact`, `diary` ou `rating`, em JSON.                   |

Valores inválidos ou armazenamento indisponível usam o padrão. Rascunhos, sessão, filtros privados e abertura da gaveta não são persistidos. Filtros, ordenação e página do catálogo/biblioteca ficam na URL. `useSearchQuery` compartilha debounce de 350 ms e limpeza no unmount; `useLibraryFilters` aplica pesquisa pendente e seleção juntas. A consulta consome AbortSignal para cancelar a anterior. Cooldown e estados de erro respeitam `Retry-After`.

A lateral tem 250 px ou 72 px a partir de 1024 px. Abaixo disso, `AppDialog` apresenta a navegação como gaveta, fechando ao navegar, pressionar Escape ou clicar fora. Diálogo nativo concentra foco e restauração; `AppMenu` usa popover nativo, setas, Home/End e fechamento por clique externo/Escape. Páginas recebem o elemento do gatilho por referências Vue, sem seletores globais de controles.

O conteúdo usa a rolagem principal e limite de 1600 px; cabeçalho e lateral são sticky. Não introduzir um `main` com altura fixa e rolagem concorrente.

## Componentes e Tailwind

A entrada é `src/styles/app.css`. `tokens.css` centraliza superfícies, texto, bordas, destaque verde e temas com base de 16 px. `@theme inline` expõe tokens semânticos. Verde de texto no claro é mais escuro que o verde de ação, preservando contraste.

- Compor layouts com utilitários; extrair padrões repetidos para componentes Vue.
- Usar props tipadas para variantes e tamanhos de `AppButton`, `ButtonLink` e controles.
- Manter classes completas e estáticas. Não construir nomes como `bg-${color}`.
- `controls.css` define as variantes de controles em camada `components`; `components.css` contém apenas o comportamento básico da capa. Utilitários podem sobrescrever esses padrões.
- `main.css` contém base, foco e movimento reduzido. Não adicionar regras globais de aparência para títulos, SVGs ou formulários.
- CSS próprio permanece apropriado para temas e estrutura do diálogo. Não depender da ordem textual de utilitários conflitantes.
- `prettier-plugin-tailwindcss` ordena classes usando a entrada CSS do projeto. Executar `npm run format`; CI exige `npm run format:check`.

`FormField` associa rótulo, ajuda e erro ao controle. O slot fornece `control`, aplicado com `v-bind`. Campos mantêm valores numéricos/nulos e o rascunho vazio até a normalização no envio. Controles de toque têm fonte de 16 px e alvos mínimos de 44 px. Abas oferecem setas/Home/End; cada página fornece IDs, seleção e painel.

Configurações separam perfil, aparência e segurança. Favoritos separam entradas de catálogo e textos salvos. Atividades e comentários possuem componentes próprios; consultas e operações continuam nos módulos de cada funcionalidade.

## Regras preservadas e manutenção

Sanctum usa cookies/CSRF e uma recuperação de 419. Não armazenar tokens. Expiração limpa sessão, consultas e rascunhos. O editor mantém um PATCH parcial transacional, `expected_review_id`, conflito 409 com revisão do rascunho, Completed com review obrigatória na franquia e temporadas com review opcional. Conversões de audiência pertencem ao backend.

Antes de alterar: confirmar branch e alterações locais. Reutilizar o proprietário da regra, executar formatação, lint, tipos, testes pertinentes e build. Para fluxo, foco ou responsividade, executar Playwright com API real e SQLite descartável. `npm run test:container` valida build Linux e Nginx em container temporário.

Documentar limitações do backend e manter seus testes ativos. Não simular respostas na aplicação. A matriz administrativa positiva e entrega de e-mail dependem das fixtures/ambiente documentados em `BACKEND-INTEGRATION.md`.

Commits permanecem na `frontend`, limitados ao frontend/CI web. PHP, migrations, fixtures, banco da aplicação e publicação são entregas separadas.

## Personagens, citações e tiers

`features/characters` contém catálogo/biblioteca, detalhe, formulários e histórico. O bloco da home usa a coleção pessoal ordenada por nota; o perfil consulta apenas conteúdo permitido pela API. A leitura de entrada própria busca por nome e confirma o ID, percorrendo páginas quando necessário, pois a coleção atual não aceita `character_id`.

`features/quotes` concentra o contrato por personagem, consultas paginadas e `QuoteCard`. Spoilers são revelados em memória por citação, com consentimento reiniciado quando a identidade muda. O bloco global da home fica em estado de indisponibilidade até existir o endpoint documentado em BACKEND-INTEGRATION; não possui fallback estático ou consultas por personagem.

`features/tiers` concentra escalas, entradas de todas as páginas, formulário de configuração e ações com revisão. `TierSelect` participa do PATCH dos editores existentes, preservando campos omitidos e modo automático/manual. Alterações de tier não enviam `review` quando o texto não muda. A visualização oferece controles de posição por teclado e exportação PNG da coleção completa autorizada, com fallback de capas, timeout e cancelamento ao sair da página. Exportações acima do limite de 16000 px de altura falham explicitamente, sem gerar uma imagem parcial.

Os prefixos `characters`, `character-lists`, `quotes`, `tiers` e `tier-items` participam do cache compartilhado e são descartados nas mudanças de sessão/acesso. Feed usa chave composta por tipo e ID; reviews/salvamentos/notificações reconhecem `character`.

A fidelidade usa os HTMLs originais para proporções, superfícies e movimentos: transição da lateral, capa inclinada, overlays no hover/foco, zoom e cartões com borda/sombra. Em dispositivos sem hover as informações ficam visíveis; movimento reduzido é respeitado. Não copiar o app.js, contadores, avaliações ou registros fictícios do protótipo.
