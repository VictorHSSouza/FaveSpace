import { execFileSync } from 'node:child_process';

const name = `favespace-web-check-${process.pid}`;
const image = `${name}:local`;
const docker = (...args: string[]) => execFileSync('docker', args, { encoding: 'utf8' }).trim();
let container: string | undefined;
let built = false;
try {
  execFileSync('docker', ['build', '--tag', image, '.'], { stdio: 'inherit' });
  built = true;
  container = docker(
    'run',
    '--detach',
    '--name',
    name,
    '--cap-drop=ALL',
    '--security-opt=no-new-privileges:true',
    '--publish',
    '127.0.0.1::8080',
    '--env',
    'API_UPSTREAM=http://127.0.0.1:9',
    image,
  );
  const mapping = docker('port', container, '8080/tcp');
  const port = mapping.match(/127\.0\.0\.1:(\d+)/)?.[1];
  if (!port) throw new Error(`Unexpected port mapping: ${mapping}`);
  const origin = `http://127.0.0.1:${port}`;
  let ready = false;
  for (let attempt = 0; attempt < 40 && !ready; attempt++) {
    ready = await fetch(`${origin}/healthz`)
      .then((response) => response.ok)
      .catch(() => false);
    if (!ready) await new Promise((resolve) => setTimeout(resolve, 500));
  }
  if (!ready) throw new Error('Nginx did not become healthy.');
  let html = '';
  for (const route of ['/', '/biblioteca', '/biblioteca/1', '/explorar', '/tiers', '/entrar']) {
    const response = await fetch(origin + route);
    html = await response.text();
    if (!response.ok || !html.includes('<div id="app">'))
      throw new Error(`SPA route failed: ${route}`);
    if (!response.headers.get('cache-control')?.includes('no-cache'))
      throw new Error(`SPA route must revalidate: ${route}`);
  }
  const asset = html.match(/src="(\/assets\/[^" ]+\.js)"/)?.[1];
  if (!asset) throw new Error('Production JavaScript entry is missing.');
  const response = await fetch(origin + asset);
  if (!response.ok || !response.headers.get('cache-control')?.includes('immutable'))
    throw new Error('Hashed asset must be available and immutable.');
  if ((await fetch(`${origin}/assets/missing.js`)).status !== 404)
    throw new Error('Missing assets must return 404.');
  for (const [file, type] of [
    ['/sw.js', 'javascript'],
    ['/manifest.webmanifest', 'application/manifest+json'],
  ] as const) {
    const { ok, headers } = await fetch(origin + file);
    if (!ok || !headers.get('content-type')?.includes(type))
      throw new Error(`Unexpected response for ${file}: ${headers.get('content-type')}`);
    if (!headers.get('cache-control')?.includes('no-cache'))
      throw new Error(`Installed app file must revalidate: ${file}`);
  }
  for (const route of ['/api/v1/user', '/sanctum/csrf-cookie', '/app/favespace']) {
    if ((await fetch(origin + route)).status !== 502)
      throw new Error(`Proxy route must not fall back to SPA HTML: ${route}`);
  }
  console.log('Linux container: health, SPA routes, asset caching and proxy separation passed.');
} catch (error) {
  if (container) console.error(docker('logs', container));
  throw error;
} finally {
  if (container) docker('rm', '--force', container);
  if (built) docker('image', 'rm', image);
}
