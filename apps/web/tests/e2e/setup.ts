import { execFileSync } from 'node:child_process';
import { mkdirSync, writeFileSync } from 'node:fs';
import path from 'node:path';
import { request } from '@playwright/test';

export default async function setup() {
  const result = execFileSync('php', ['tests/Fixtures/browser.php'], {
    cwd: path.resolve('../api'),
    env: { ...process.env, APP_ENV: 'local', FAVESPACE_E2E: '1', PAO_DISABLE: '1' },
    encoding: 'utf8',
  });
  mkdirSync('test-results', { recursive: true });
  let fixtures: unknown;
  try {
    fixtures = JSON.parse(result);
  } catch {
    throw new Error(`Browser fixtures returned invalid output: ${result.slice(0, 1500)}`);
  }
  writeFileSync('test-results/fixtures.json', JSON.stringify(fixtures));
  const client = await request.newContext({
    baseURL: 'http://localhost:3000',
    extraHTTPHeaders: { Accept: 'application/json', Origin: 'http://localhost:3000' },
  });
  try {
    const initialized = await client.get('/sanctum/csrf-cookie');
    if (!initialized.ok())
      throw new Error(
        `CSRF initialization failed (${initialized.status()}): ${(await initialized.text()).slice(0, 1500)}`,
      );
    const cookie = (await client.storageState()).cookies.find((item) => item.name === 'XSRF-TOKEN');
    if (!cookie) throw new Error('CSRF initialization failed.');
    const login = await client.post('/api/v1/login', {
      data: { email: 'reader@favespace.test', password: 'BrowserPassword123!' },
      headers: { 'X-XSRF-TOKEN': decodeURIComponent(cookie.value) },
    });
    if (!login.ok()) throw new Error(`Browser fixture login failed (${login.status()}).`);
    await client.storageState({ path: 'test-results/reader-session.json' });
  } finally {
    await client.dispose();
  }
}
