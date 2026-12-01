import { spawn, type ChildProcess } from 'node:child_process';
import { existsSync, mkdirSync, readFileSync } from 'node:fs';
import net from 'node:net';
import path from 'node:path';
import { fileURLToPath, pathToFileURL } from 'node:url';
import { setTimeout as delay } from 'node:timers/promises';

interface PreviewSettings {
  apiDirectory?: string;
  provider?: string;
}

/** Portas do preview; mude com WEB_PORT/API_PORT para rodar ao lado de outro servidor. */
export function previewPorts(env: NodeJS.ProcessEnv = process.env) {
  const read = (value: string | undefined, fallback: number) => {
    const port = Number(value || fallback);
    if (!Number.isInteger(port) || port < 1 || port > 65535)
      throw new Error(`Porta inválida: ${value}`);
    return port;
  };
  return { web: read(env.WEB_PORT, 3000), api: read(env.API_PORT, 8079) };
}

export function previewEnvironment(
  webDirectory: string,
  settings: PreviewSettings = {},
  ports = previewPorts(),
) {
  const web = `localhost:${ports.web}`;
  const runtime = path.join(webDirectory, '.local');
  const apiDirectory = path.resolve(webDirectory, settings.apiDirectory || '../api');
  const cache = (name: string) => {
    const relative = path.relative(apiDirectory, path.join(runtime, name));
    if (path.isAbsolute(relative))
      throw new Error('O backend e o preview precisam estar no mesmo volume.');
    return relative;
  };
  const provider = settings.provider || 'anilist';
  if (!['anilist', 'jikan', 'mal'].includes(provider))
    throw new Error('Provider de preview inválido.');
  return {
    apiDirectory,
    runtime,
    environment: {
      APP_ENV: 'local',
      APP_DEBUG: 'false',
      PAO_DISABLE: '1',
      // Exclusive to the disposable preview fixture; never use for deployment.
      APP_KEY: 'base64:' + Buffer.alloc(32, 7).toString('base64'),
      APP_CONFIG_CACHE: cache('preview-config.php'),
      APP_ROUTES_CACHE: cache('preview-routes.php'),
      APP_SERVICES_CACHE: cache('preview-services.php'),
      APP_PACKAGES_CACHE: cache('preview-packages.php'),
      DB_CONNECTION: 'sqlite',
      DB_DATABASE: path.join(runtime, 'favespace_integration_preview.sqlite'),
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
      ANIME_PROVIDER: provider,
      LOG_CHANNEL: 'stderr',
      VIEW_COMPILED_PATH: path.join(runtime, 'preview-views'),
      FRONTEND_URL: `http://${web}`,
      APP_URL: `http://${web}`,
      CORS_ALLOWED_ORIGINS: `http://${web}`,
      SANCTUM_STATEFUL_DOMAINS: `${web},localhost:${ports.api}`,
      VITE_API_ORIGIN: '',
      VITE_DEV_API_TARGET: `http://127.0.0.1:${ports.api}`,
    },
  };
}

async function portUsed(port: number, host: string): Promise<boolean> {
  return new Promise((resolve) => {
    const socket = net.createConnection({ port, host });
    const finish = (used: boolean) => {
      socket.destroy();
      resolve(used);
    };
    socket.setTimeout(500, () => finish(false));
    socket.once('connect', () => finish(true));
    socket.once('error', () => finish(false));
  });
}

async function waitFor(url: string, origin: string, status: number, stopped: () => boolean) {
  for (let attempt = 0; attempt < 60 && !stopped(); attempt++) {
    try {
      const response = await fetch(url, {
        headers: { Accept: 'application/json', Origin: origin },
        signal: AbortSignal.timeout(1500),
      });
      if (response.status === status) return;
      if (response.status >= 500)
        throw new Error(`${url} retornou ${response.status}; consulte o erro da API acima.`);
    } catch (error) {
      if (error instanceof Error && error.message.includes('retornou')) throw error;
    }
    await delay(250);
  }
  if (stopped()) return;
  throw new Error(`Não foi possível iniciar ${url}.`);
}

/** Lê `.local/preview.json` e confere que o banco do preview existe (nunca cria um). */
export function loadPreview(ports = previewPorts()) {
  const webDirectory = fileURLToPath(new URL('../', import.meta.url));
  const settingsFile = path.join(webDirectory, '.local', 'preview.json');
  const settings = existsSync(settingsFile)
    ? (JSON.parse(readFileSync(settingsFile, 'utf8').replace(/^\uFEFF/, '')) as PreviewSettings)
    : {};
  const config = previewEnvironment(webDirectory, settings, ports);
  if (!existsSync(config.environment.DB_DATABASE))
    throw new Error(
      `Banco de preview não encontrado: ${config.environment.DB_DATABASE}. Nenhum banco foi criado ou reinicializado.`,
    );
  return { webDirectory, config };
}

async function main() {
  const ports = previewPorts();
  const { webDirectory, config } = loadPreview(ports);
  const site = `http://localhost:${ports.web}`;
  const router = path.join(
    config.apiDirectory,
    'vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php',
  );
  if (!existsSync(router))
    throw new Error(
      'Backend não encontrado. Configure apiDirectory em apps/web/.local/preview.json.',
    );
  for (const port of [ports.web, ports.api]) {
    if ((await portUsed(port, '127.0.0.1')) || (await portUsed(port, '::1')))
      throw new Error(
        `Porta ${port} ocupada. Encerre o servidor anterior ou escolha outra com WEB_PORT/API_PORT. Nenhum processo foi interrompido.`,
      );
  }
  mkdirSync(config.environment.VIEW_COMPILED_PATH, { recursive: true });
  const children: ChildProcess[] = [];
  let stopping = false;
  const stop = (code = 0) => {
    if (stopping) return;
    stopping = true;
    process.exitCode = code;
    for (const child of children) if (child.exitCode === null) child.kill();
  };
  const start = (command: string, args: string[], cwd: string) => {
    const child = spawn(command, args, {
      cwd,
      env: { ...process.env, ...config.environment },
      stdio: 'inherit',
      windowsHide: true,
    });
    children.push(child);
    child.once('error', (error) => {
      console.error(error.message);
      stop(1);
    });
    child.once('exit', (code) => {
      if (!stopping) {
        console.error(`Servidor encerrado (${code ?? 'sinal'}).`);
        stop(code || 1);
      }
    });
  };
  process.once('SIGINT', () => stop());
  process.once('SIGTERM', () => stop());
  try {
    start(
      process.env.PHP_BINARY || 'php',
      ['-S', `127.0.0.1:${ports.api}`, router],
      path.join(config.apiDirectory, 'public'),
    );
    await waitFor(`http://127.0.0.1:${ports.api}/sanctum/csrf-cookie`, site, 204, () => stopping);
    if (stopping) return;
    start(
      process.execPath,
      [
        path.join(webDirectory, 'node_modules/vite/bin/vite.js'),
        '--host',
        'localhost',
        '--port',
        String(ports.web),
        '--strictPort',
      ],
      webDirectory,
    );
    await waitFor(`${site}/sanctum/csrf-cookie`, site, 204, () => stopping);
    if (stopping) return;
    console.log(
      `\nFaveSpace: ${site}\nProxy /api e /sanctum → http://127.0.0.1:${ports.api}\nCtrl+C encerra os dois servidores. O banco existente foi preservado.\n`,
    );
  } catch (error) {
    stop(1);
    throw error;
  }
}

if (process.argv[1] && import.meta.url === pathToFileURL(path.resolve(process.argv[1])).href) {
  void main().catch((error: unknown) => {
    console.error(error instanceof Error ? error.message : error);
    process.exitCode = 1;
  });
}
