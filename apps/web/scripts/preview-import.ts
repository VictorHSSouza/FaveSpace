import { spawnSync } from 'node:child_process';
import { fileURLToPath } from 'node:url';
import { loadPreview } from './dev-preview.ts';

/**
 * Importa animes pelo nome (com personagens) do provider para o banco do preview.
 * Ex.: npm run preview:import -- "Frieren" "Re:Zero" "Bocchi the Rock"
 */
const titles = process.argv.slice(2).filter(Boolean);
if (!titles.length) {
  console.error('Uso: npm run preview:import -- "<título>" ["<título>" ...]');
  process.exit(1);
}

const { config } = loadPreview();
const php = process.env.PHP_BINARY || 'php';
const env = {
  ...process.env,
  ...config.environment,
  PREVIEW_API_DIR: config.apiDirectory,
  // Os títulos vão por variável de ambiente para não depender das aspas do shell.
  PREVIEW_IMPORT_TITLES: JSON.stringify(titles),
};
const run = (args: string[]) =>
  spawnSync(php, args, { cwd: config.apiDirectory, env, stdio: 'inherit', windowsHide: true });

const imported = run([fileURLToPath(new URL('./preview-import.php', import.meta.url))]);
if (imported.error) console.error(imported.error.message);
// Agrupa as temporadas novas em franquias, para aparecerem no Explorar.
const rebuilt = run(['artisan', 'anime:rebuild-franchises']);
process.exitCode = imported.status || rebuilt.status || 0;
