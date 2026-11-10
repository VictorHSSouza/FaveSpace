import { defineConfig, devices } from '@playwright/test';
import path from 'node:path';

const database = path.resolve('../api/database/browser-tests.sqlite');
export default defineConfig({
  testDir: './tests/e2e',
  fullyParallel: false,
  workers: 1,
  forbidOnly: !!process.env.CI,
  retries: process.env.CI ? 1 : 0,
  reporter: [['list'], ['html', { open: 'never' }]],
  use: {
    baseURL: 'http://localhost:3000',
    trace: 'retain-on-failure',
    screenshot: 'only-on-failure',
    launchOptions: { executablePath: process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE_PATH },
  },
  projects: [{ name: 'chromium', use: { ...devices['Desktop Chrome'] } }],
  webServer: [
    {
      command: 'php artisan serve --host=0.0.0.0 --port=8000 --no-reload',
      cwd: '../api',
      url: 'http://127.0.0.1:8000/up',
      reuseExistingServer: process.env.FAVESPACE_E2E_REUSE_SERVER === '1',
      env: {
        APP_ENV: 'local',
        DB_CONNECTION: 'sqlite',
        DB_DATABASE: database,
        DB_URL: 'null',
        DB_CACHE_CONNECTION: 'sqlite',
        DB_CACHE_LOCK_CONNECTION: 'sqlite',
        SESSION_CONNECTION: 'sqlite',
        SESSION_DOMAIN: 'null',
        SESSION_SECURE_COOKIE: 'false',
        SESSION_DRIVER: 'database',
        CACHE_STORE: 'database',
        QUEUE_CONNECTION: 'sync',
        MAIL_MAILER: 'log',
        FRONTEND_URL: 'http://localhost:3000',
        SANCTUM_STATEFUL_DOMAINS: 'localhost:3000,localhost:8000',
      },
    },
    {
      command: 'npm run dev',
      env: { VITE_API_ORIGIN: '', VITE_DEV_API_TARGET: 'http://127.0.0.1:8000' },
      url: 'http://localhost:3000',
      reuseExistingServer: process.env.FAVESPACE_E2E_REUSE_SERVER === '1',
    },
  ],
});
