import path from 'node:path';
function testPort(name: string, fallback: number) {
  const value = Number(process.env[name] ?? fallback);
  if (!Number.isInteger(value) || value < 1024 || value > 65535) throw new Error(`Invalid ${name}`);
  return value;
}
export const browserPort = testPort('WEB_TEST_PORT', 3079);
export const apiPort = testPort('WEB_TEST_API_PORT', 8079);
export const realtimePort = testPort('WEB_TEST_REALTIME_PORT', 8069);
export const browserOrigin = `http://localhost:${browserPort}`;
export const database = path.resolve(`.local/favespace_integration_browser_${browserPort}.sqlite`);
export const browserOutput = path.resolve('test-results/browser');
export const testEnvironment = {
  APP_ENV: 'testing',
  APP_KEY: 'base64:' + Buffer.alloc(32, 7).toString('base64'),
  APP_DEBUG: 'false',
  PAO_DISABLE: '1',
  APP_CONFIG_CACHE: path.resolve(`.local/e2e-config-${browserPort}.php`),
  APP_ROUTES_CACHE: path.resolve(`.local/e2e-routes-${browserPort}.php`),
  DB_CONNECTION: 'sqlite',
  DB_DATABASE: database,
  DB_URL: '',
  DB_CACHE_CONNECTION: 'sqlite',
  DB_CACHE_LOCK_CONNECTION: 'sqlite',
  SESSION_CONNECTION: 'sqlite',
  SESSION_DRIVER: 'database',
  SESSION_DOMAIN: 'null',
  SESSION_SECURE_COOKIE: 'false',
  CACHE_STORE: 'array',
  QUEUE_CONNECTION: 'sync',
  MAIL_MAILER: 'array',
  BROADCAST_CONNECTION: 'reverb',
  REVERB_HOST: '127.0.0.1',
  REVERB_PORT: String(realtimePort),
  REVERB_SERVER_PORT: String(realtimePort),
  ANIME_PROVIDER: 'jikan',
  FRONTEND_URL: browserOrigin,
  CORS_ALLOWED_ORIGINS: browserOrigin,
  SANCTUM_STATEFUL_DOMAINS: `localhost:${browserPort},localhost:${apiPort}`,
};
