import { expect, test, type Page } from '@playwright/test';
import { apiPort, browserOrigin } from './environment';
import { artisan, seedBrowser } from './setup';

const password = 'integration-password123';

async function signIn(page: Page, who: string) {
  await page.goto('/entrar');
  await page
    .getByLabel('E-mail ou nome de usuário', { exact: true })
    .fill(`${who}@integration.example.test`);
  await page.getByLabel('Senha', { exact: true }).fill(password);
  await page.getByRole('button', { name: 'Entrar', exact: true }).click();
  await expect(page).toHaveURL((url) => url.pathname === '/', { timeout: 20000 });
}

test('o botão do Google leva ao Google com o retorno certo e os avisos da volta aparecem', async ({
  page,
}) => {
  seedBrowser();
  await page.goto('/entrar');
  const button = page.getByRole('link', { name: 'Entrar com o Google' });
  await expect(button).toBeVisible();
  const href = await button.getAttribute('href');
  expect(href).toBe('/api/v1/auth/google/redirect');

  // Só a ida: o teste não segue até o Google.
  const response = await page.request.get(`http://127.0.0.1:${apiPort}${href}`, {
    maxRedirects: 0,
  });
  expect(response.status()).toBe(302);
  const google = new URL(response.headers().location!);
  expect(google.host).toBe('accounts.google.com');
  expect(google.searchParams.get('redirect_uri')).toBe(
    `${browserOrigin}/api/v1/auth/google/callback`,
  );
  expect(google.searchParams.get('scope')).toBe('openid profile email');

  await page.getByRole('button', { name: 'Criar conta', exact: true }).click();
  await expect(page.getByRole('link', { name: 'Criar conta com o Google' })).toBeVisible();

  await page.goto('/entrar?google=nao-confirmado');
  await expect(page.getByText('O Google não confirmou esse e-mail.')).toBeVisible();

  // Cadastro pelo Google sem ter passado pelo Google (ou depois de meia hora).
  await page.goto('/entrar?modo=google');
  await expect(page.getByText('O tempo para terminar o cadastro acabou.')).toBeVisible();
  await expect(page.getByRole('link', { name: 'Continuar com o Google' })).toBeVisible();
});

test('conta criada pelo Google cria uma senha e só então desliga o Google', async ({ page }) => {
  seedBrowser();
  artisan(
    'tinker',
    "--execute=App\\Models\\User::where('email', 'member@integration.example.test')->firstOrFail()->forceFill(['google_id' => 'e2e-sub', 'password_changed_at' => null])->save();",
  );
  await signIn(page, 'member');
  await page.goto('/configuracoes/conta');

  await expect(
    page.getByText('Sua conta foi criada com o Google e ainda não tem senha.'),
  ).toBeVisible();
  await expect(page.getByText('Ligado. Para desligar, crie uma senha antes.')).toBeVisible();
  await expect(page.getByRole('button', { name: 'Desligar' })).toBeDisabled();

  await page.getByRole('button', { name: 'Criar senha' }).click();
  const dialog = page.getByRole('dialog', { name: 'Criar senha' });
  await dialog.getByLabel('Senha', { exact: true }).fill('senha-nova-123');
  await dialog.getByLabel('Confirmar senha').fill('senha-nova-123');
  await dialog.getByRole('button', { name: 'Criar senha' }).click();
  await expect(page.getByText('Senha criada. Agora você também entra com ela.')).toBeVisible();
  await expect(page.getByRole('button', { name: 'Trocar senha' })).toBeVisible();

  await page.getByRole('button', { name: 'Desligar' }).click();
  await page.getByRole('dialog').getByRole('button', { name: 'Desligar' }).click();
  await expect(page.getByText('Google desligado.')).toBeVisible();
  await expect(page.getByRole('link', { name: 'Ligar o Google' })).toHaveAttribute(
    'href',
    '/api/v1/auth/google/redirect?intent=link',
  );
});
