# Organização do frontend

O frontend mantém Vue 3, TypeScript, Vue Router, TanStack Query, Axios e Tailwind. A refatoração preserva rotas, contratos da API, tema verde e apresentação responsiva. Capacitor fica para a futura entrega mobile; Ionic não é uma dependência.

## Onde colocar cada responsabilidade

| Local                                            | Responsabilidade                                                                           |
| ------------------------------------------------ | ------------------------------------------------------------------------------------------ |
| `src/app` e `src/layouts`                        | Inicialização, rotas, sessão expirada e estrutura de navegação.                            |
| `src/features/<área>/*.vue`                      | Compor a tela, coordenar rota, seleção, paginação e estado visual.                         |
| `src/features/<área>/queries.ts`                 | Chaves de cache, consultas reativas, cancelamento, condições de acesso e paginação remota. |
| `src/features/<área>/api.ts`                     | Endpoints, parâmetros e tipos de resposta; usa o transporte compartilhado.                 |
| `src/features/<área>/use*.ts`                    | Coordenar formulários e ações: envio, erros, cooldown, conflitos e invalidação.            |
| `src/features/<área>/types.ts`                   | Contratos específicos da funcionalidade.                                                   |
| `src/features/<área>/form.ts`, `library.ts` etc. | Regras e projeções puras, independentes dos componentes.                                   |
| `src/types/shared.ts`                            | Identidade, paginação e audiências compartilhadas.                                         |
| `src/components/ui`                              | Componentes visuais sem conhecimento dos endpoints ou das regras de uma funcionalidade.    |
| `src/lib`                                        | Transporte, sessão de cache, aparência, mensagens e execução de ações.                     |

Uma funcionalidade só recebe os arquivos de que precisa. Não criar pastas ou serviços vazios para seguir um modelo. O arquivo `types/api.ts` oferece reexports de compatibilidade; código novo importa do proprietário do contrato.

`VisibilitySelect` pertence a perfis: consulta a privacidade do proprietário e limita as opções de audiência. Isso é uma regra de produto e não um controle visual genérico.

## Dados e operações

O fluxo de leitura é **página → hook de consulta → função de API → HTTP**. O fluxo de escrita é **evento → composable de ação → função de API → invalidação**. O lint impede consultas TanStack e importações de transporte/API diretamente nos componentes Vue.

As chaves ficam nas respectivas funcionalidades. Seus primeiros segmentos são preservados para manter o cache compatível. `invalidateAfter` centraliza os efeitos das operações; `resetSocialCache` cancela consultas e descarta o conteúdo após mudanças de relacionamento ou privacidade. Não criar outra instância de QueryClient ou um cache paralelo.

O estado remoto fica no TanStack Query. Filtros do catálogo permanecem na URL. Rascunhos e seleção são locais e não são persistidos. Aparência continua sendo a única preferência salva no navegador.

`useAction` continua responsável por envio único, erros e Retry-After. Não adicionar tentativas automáticas às escritas. A recuperação única de CSRF permanece no transporte, e o encerramento da sessão cancela consultas e apaga o cache.

O editor da lista usa um único salvamento transacional. `form.ts` mantém campos omitidos versus `null`, `expected_review_id` e a incorporação de alterações externas sem perder o rascunho. `useListEditor` coordena o conflito e a validação de audiência; o componente apresenta o formulário. Não substituir uma review atual inacessível por uma histórica.

## Componentes e estilos

- `AppButton` oferece variantes `default`, `primary`, `ghost` e `danger`, tamanhos `sm`/`md`, carregamento e desabilitado. Informar `type` explicitamente no código novo; sem ele, permanece o comportamento HTML de envio dentro de formulários.
- `ButtonLink` navega com RouterLink; `IconButton` exige nome acessível. A aparência de botão não muda a semântica de um link.
- `AppInput`, `AppSelect` e `AppTextarea` preservam v-model e os atributos nativos. Select mantém valores `null` e IDs numéricos; input numérico mantém o rascunho vazio para a normalização no envio.
- `FormField` associa label, ajuda e erros da API ao controle. Seu slot fornece `control`, aplicado com `v-bind="control"`. Labels que envolvem checkbox continuam usando HTML nativo.
- `AppTabs` coordena setas, Home e End; cada tela fornece seleção, IDs, painel e tabindex. `ConfirmDialog` usa diálogo nativo, IDs únicos e restauração de foco.
- `PageHeading`, `AsyncState`, `StatusMessage`, paginação, capas e avatares fornecem padrões comuns. Componentes específicos continuam próximos da funcionalidade.

```vue
<FormField v-slot="{ control }" label="Nome" name="name" :error="error">
  <AppInput v-bind="control" v-model="form.name" autocomplete="name" required />
</FormField>
<AppButton type="submit" variant="primary" :loading="busy">Salvar</AppButton>
```

A entrada CSS é `styles/app.css`. Os temas ficam em `tokens.css`; cores, dimensões recorrentes e raios são expostos pelo `@theme`. `controls.css` usa Tailwind para as variantes; `components.css` reúne estilos dos padrões compartilhados. `main.css` mantém a estrutura da aplicação e os padrões restantes de conteúdo.

Os estilos de componentes ficam na camada `components`, permitindo que utilitários das telas prevaleçam. Não depender da ordem textual de classes Tailwind conflitantes. Evitar aparência global para todos os inputs, selects, labels e botões. CSS próprio permanece válido para temas, seletores estruturais e particularidades responsivas.

Minha lista conserva tabela semântica em contêiner largo e lista com Grid em contêiner estreito. Ambas usam a mesma consulta, projeção de dados, componentes de campos, paginação e editor. Somente a apresentação visível participa do teclado. Não substituir links e ações independentes por um botão envolvendo a linha inteira.

## Alterar e verificar

1. Identificar o proprietário da regra e reutilizar os padrões existentes.
2. Adicionar uma função de API somente quando houver uma operação real; manter endpoints fora dos templates.
3. Concentrar regras puras fora dos composables quando puderem ser testadas sem Vue.
4. Executar lint, tipos, testes pertinentes e build. Executar navegador para alterações de fluxo, formulário, foco ou responsividade.
5. Documentar limitações do backend e manter seus testes ativos; não simular respostas na aplicação para contorná-las.

Os comandos e o isolamento de SQLite estão no README. Nunca usar o banco de preview como banco dos testes. Commits permanecem na branch `frontend`, limitados ao frontend/CI web. PHP, migrations, fixtures e publicação pertencem a entregas separadas.
