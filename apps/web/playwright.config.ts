import { defineConfig, devices } from '@playwright/test';
import { mkdirSync, existsSync, writeFileSync } from 'node:fs';
import { database, testEnvironment } from './tests/e2e/environment';
mkdirSync('test-results', { recursive: true });
if (!existsSync(database)) writeFileSync(database, '');
export default defineConfig({
  testDir: './tests/e2e',
  fullyParallel: false,
  workers: 1,
  timeout: 60000,
  forbidOnly: !!process.env.CI,
  retries: process.env.CI ? 1 : 0,
  reporter: [['list'], ['html', { open: 'never' }]],
  use: {
    baseURL: 'http://localhost:3079',
    trace: 'retain-on-failure',
    screenshot: 'only-on-failure',
    launchOptions: { executablePath: process.env.PLAYWRIGHT_CHROMIUM_EXECUTABLE_PATH },
  },
  projects: [{ name: 'chromium', use: { ...devices['Desktop Chrome'] } }],
  webServer: [
    {
      command:
        'php -S 127.0.0.1:8079 ../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php',
      cwd: '../api/public',
      url: 'http://127.0.0.1:8079/up',
      env: { ...testEnvironment, APP_ENV: 'local' },
      timeout: 60000,
      reuseExistingServer: false,
    },
    {
      command: 'npm run build && npm run preview -- --host localhost --port 3079 --strictPort',
      url: 'http://localhost:3079',
      env: { VITE_API_ORIGIN: '', VITE_DEV_API_TARGET: 'http://127.0.0.1:8079' },
      timeout: 120000,
      reuseExistingServer: false,
    },
  ],
});
