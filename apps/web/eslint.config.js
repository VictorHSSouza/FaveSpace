import js from '@eslint/js';
import ts from 'typescript-eslint';
import vue from 'eslint-plugin-vue';
import globals from 'globals';
export default ts.config(
  {
    ignores: ['dist/**', 'node_modules/**', 'test-results/**', 'playwright-report/**', '.local/**'],
  },
  js.configs.recommended,
  ...ts.configs.recommended,
  ...vue.configs['flat/essential'],
  { languageOptions: { globals: { ...globals.browser, ...globals.node } } },
  { files: ['**/*.vue'], languageOptions: { parserOptions: { parser: ts.parser } } },
  {
    files: ['src/**/*.vue'],
    rules: {
      'no-restricted-imports': [
        'error',
        {
          paths: [{ name: '@tanstack/vue-query', message: 'Use the owning feature query hooks.' }],
          patterns: [
            {
              group: ['**/lib/http'],
              importNames: ['http', 'get', 'page', 'resource', 'send', 'csrf'],
              message: 'Transport belongs in feature API modules.',
            },
            {
              group: ['./api', '../*/api'],
              message: 'Use a feature action composable in the view.',
            },
          ],
        },
      ],
    },
  },
);
