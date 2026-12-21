import { defineConfig, devices } from '@playwright/test';
import { mkdirSync, existsSync, writeFileSync } from 'node:fs';
import path from 'node:path';
import {
  database,
  testEnvironment,
  browserPort,
  apiPort,
  realtimePort,
  browserOrigin,
  browserOutput,
} from './tests/e2e/environment';
mkdirSync(path.dirname(database), { recursive: true });
if (!existsSync(database)) writeFileSync(database, '');
export default defineConfig({
  testDir: './tests/e2e',
  outputDir: browserOutput,
  fullyParallel: false,
  workers: 1,
  timeout: 60000,
  forbidOnly: !!process.env.CI,
  retries: process.env.CI ? 1 : 0,
  reporter: [['list'], ['html', { open: 'never' }]],
  use: {
    baseURL: browserOrigin,
    // Mesmo fuso da API: em UTC, no domingo à noite o navegador já estaria na semana seguinte.
    timezoneId: 'America/Sao_Paulo',
    trace: 'retain-on-failure',
    screenshot: 'only-on-failure',
    launchOptions: { executablePath: process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE_PATH },
  },
  projects: [{ name: 'chromium', use: { ...devices['Desktop Chrome'] } }],
  webServer: [
    {
      command: `php -S 127.0.0.1:${apiPort} ../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php`,
      cwd: '../api/public',
      url: `http://127.0.0.1:${apiPort}/up`,
      env: { ...testEnvironment, APP_ENV: 'local' },
      timeout: 60000,
      reuseExistingServer: false,
    },
    {
      command: 'php artisan reverb:start',
      cwd: '../api',
      url: `http://127.0.0.1:${realtimePort}/up`,
      env: testEnvironment,
      timeout: 60000,
      reuseExistingServer: false,
    },
    {
      command: `npm run build && npm run preview -- --host localhost --port ${browserPort} --strictPort`,
      url: browserOrigin,
      env: {
        VITE_API_ORIGIN: '',
        VITE_DEV_API_TARGET: `http://127.0.0.1:${apiPort}`,
        VITE_DEV_REALTIME_TARGET: `http://127.0.0.1:${realtimePort}`,
      },
      timeout: 120000,
      reuseExistingServer: false,
    },
  ],
});
