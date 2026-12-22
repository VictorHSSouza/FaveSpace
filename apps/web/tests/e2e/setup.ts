import { execFileSync } from 'node:child_process';
import path from 'node:path';
import { apiPort, database, testEnvironment, browserPort } from './environment';
export interface Fixtures {
  character_id: number;
  owner_id: number;
  member_id: number;
  list_id: number;
  franchise_id: number;
  related_franchise_id: number;
  completed_status_id: number;
  admin_id: number;
  anime_mal_id: number;
}
/** Roda um comando da API no banco isolado do teste, como o agendador rodaria, e devolve a saída. */
export function artisan(...args: string[]): string {
  if (path.basename(database) !== `favespace_integration_browser_${browserPort}.sqlite`)
    throw new Error('Refusing a database outside the isolated browser test directory.');
  return execFileSync('php', ['artisan', ...args, '--no-interaction'], {
    cwd: path.resolve('../api'),
    env: { ...process.env, ...testEnvironment },
    encoding: 'utf8',
  });
}
export function seedBrowser(): Fixtures {
  if (
    path.basename(database) !== `favespace_integration_browser_${browserPort}.sqlite` ||
    path.dirname(database) !== path.resolve('.local')
  )
    throw new Error('Refusing a database outside the isolated browser test directory.');
  const options = {
    cwd: path.resolve('../api'),
    env: { ...process.env, ...testEnvironment },
    encoding: 'utf8' as const,
  };
  try {
    execFileSync('php', ['artisan', 'migrate:fresh', '--force', '--no-interaction'], options);
  } catch (error) {
    // Sem isto, a falha mostra só o comando, não o motivo.
    const { stdout = '', stderr = '' } = error as { stdout?: string; stderr?: string };
    throw new Error(`migrate:fresh failed:\n${String(stderr || stdout).slice(-2000)}`, {
      cause: error,
    });
  }
  const output = execFileSync(
    'php',
    ['artisan', 'db:seed', '--class=FrontendIntegrationSeeder', '--force', '--no-interaction'],
    options,
  );
  const line = output
    .split(/\r?\n/)
    .find((line) => line.trim().startsWith('{') && line.includes('owner_id'));
  if (!line) throw new Error('Integration seeder did not return fixture IDs.');
  return JSON.parse(line) as Fixtures;
}

/** Confirma o e-mail da conta como o link do e-mail faria (o envio de verdade não sai do teste). */
export function confirmEmail(email: string) {
  artisan(
    'tinker',
    `--execute=App\\Models\\User::where('email', '${email}')->firstOrFail()->markEmailAsVerified();`,
  );
}

/** Link que a API manda ao endereço novo numa troca de e-mail, assinado como o de verdade. */
export function emailChangeLink(email: string): string {
  return artisan(
    'tinker',
    `--execute=$u = App\\Models\\User::where('email', '${email}')->firstOrFail(); Illuminate\\Support\\Facades\\URL::forceRootUrl('http://localhost:${apiPort}'); echo Illuminate\\Support\\Facades\\URL::temporarySignedRoute('email.change.confirm', now()->addHour(), ['id' => $u->id, 'hash' => sha1($u->pending_email)]);`,
  ).trim();
}
