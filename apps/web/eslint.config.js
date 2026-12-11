import js from '@eslint/js';
import ts from 'typescript-eslint';
import vue from 'eslint-plugin-vue';
import globals from 'globals';

export default ts.config(
  { ignores: ['dist/**', 'node_modules/**', '.local/**'] },
  js.configs.recommended,
  ...ts.configs.recommended,
  ...vue.configs['flat/recommended'],
  { languageOptions: { globals: { ...globals.browser, ...globals.node } } },
  { files: ['**/*.vue'], languageOptions: { parserOptions: { parser: ts.parser } } },
  {
    rules: {
      // Confirmações usam o ConfirmDialog (composables/useConfirm), não a janela do navegador.
      'no-alert': 'error',
      // Prettier cuida da formatação; estas regras de estilo do Vue conflitam com ele.
      'vue/max-attributes-per-line': 'off',
      'vue/singleline-html-element-content-newline': 'off',
      'vue/html-self-closing': 'off',
      'vue/html-indent': 'off',
      'vue/html-closing-bracket-newline': 'off',
      'vue/multiline-html-element-content-newline': 'off',
      'vue/multi-word-component-names': 'off',
      // Props opcionais do TypeScript já são undefined por padrão.
      'vue/require-default-prop': 'off',
    },
  },
  {
    // As páginas e componentes falam com a API só através de src/api.
    files: ['src/pages/**', 'src/components/**'],
    rules: {
      'no-restricted-imports': [
        'error',
        { patterns: [{ group: ['**/lib/http'], importNames: ['http'], message: 'Use src/api.' }] },
      ],
    },
  },
);
