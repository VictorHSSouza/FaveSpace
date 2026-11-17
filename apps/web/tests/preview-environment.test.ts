// @vitest-environment node
import path from 'node:path';
import { expect, it } from 'vitest';
import { previewEnvironment } from '../scripts/dev-preview';

it('inicia frontend e Sanctum com as mesmas portas, cookies e banco exclusivo', () => {
  const web = path.resolve('test-preview/web');
  const { environment, apiDirectory } = previewEnvironment(web, {
    apiDirectory: '../../backend/api',
  });
  expect(apiDirectory).toBe(path.resolve(web, '../../backend/api'));
  expect(environment).toMatchObject({
    APP_ENV: 'local',
    DB_CONNECTION: 'sqlite',
    DB_URL: '',
    SESSION_DRIVER: 'database',
    VITE_API_ORIGIN: '',
    VITE_DEV_API_TARGET: 'http://127.0.0.1:8079',
    FRONTEND_URL: 'http://localhost:3000',
    SANCTUM_STATEFUL_DOMAINS: 'localhost:3000,localhost:8079',
    ANIME_PROVIDER: 'anilist',
  });
  expect(environment.DB_DATABASE).toBe(
    path.join(web, '.local/favespace_integration_preview.sqlite'),
  );
  expect(path.resolve(apiDirectory, environment.APP_PACKAGES_CACHE)).toBe(
    path.join(web, '.local/preview-packages.php'),
  );
  expect(path.resolve(apiDirectory, environment.APP_CONFIG_CACHE)).toBe(
    path.join(web, '.local/preview-config.php'),
  );
});
it('rejeita provider desconhecido em vez de iniciar com uma configuração inesperada', () => {
  expect(() => previewEnvironment(path.resolve('web'), { provider: 'unknown' })).toThrow(
    'Provider',
  );
});
