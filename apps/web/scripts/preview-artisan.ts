import { spawnSync } from 'node:child_process';
import { loadPreview } from './dev-preview.ts';

/**
 * Roda um comando `php artisan` da API contra o banco SQLite do preview (não o .env da API).
 * Ex.: npm run preview:artisan -- anime:import
 */
const args = process.argv.slice(2);
if (!args.length) {
  console.error('Uso: npm run preview:artisan -- <comando> [opções]');
  process.exit(1);
}

const { config } = loadPreview();
const result = spawnSync(process.env.PHP_BINARY || 'php', ['artisan', ...args], {
  cwd: config.apiDirectory,
  env: { ...process.env, ...config.environment },
  stdio: 'inherit',
  windowsHide: true,
});
if (result.error) console.error(result.error.message);
process.exitCode = result.status ?? 1;
