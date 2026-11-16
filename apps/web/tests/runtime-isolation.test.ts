// @vitest-environment node
import path from 'node:path';
import { expect, it } from 'vitest';
import { browserOutput, browserPort, database, testEnvironment } from './e2e/environment';

it('mantém o banco e os caches fora da pasta limpa pelo Playwright', () => {
  for (const file of [
    database,
    testEnvironment.APP_CONFIG_CACHE,
    testEnvironment.APP_ROUTES_CACHE,
  ]) {
    expect(path.dirname(file)).toBe(path.resolve('.local'));
    expect(path.relative(browserOutput, file).startsWith('..' + path.sep)).toBe(true);
  }
  expect(path.basename(database)).toBe(`favespace_integration_browser_${browserPort}.sqlite`);
  expect(path.basename(database)).not.toBe('favespace_integration_preview.sqlite');
});
