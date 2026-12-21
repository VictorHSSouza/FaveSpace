import { expect, test, type Page } from '@playwright/test';
import { seedBrowser } from './setup';

const password = 'integration-password123';

async function signIn(page: Page, who: string, secret = password) {
  await page.goto('/entrar');
  await page
    .getByLabel('E-mail ou nome de usuário', { exact: true })
    .fill(`${who}@integration.example.test`);
  await page.getByLabel('Senha', { exact: true }).fill(secret);
  await page.getByRole('button', { name: 'Entrar', exact: true }).click();
}

test('admin vê a ficha e o histórico de acessos e encerra as sessões; quem não é admin não vê', async ({
  page,
  browser,
}) => {
  test.setTimeout(120000);
  seedBrowser();
  // A conta investigada erra a senha e depois entra.
  const member = await browser.newPage();
  await signIn(member, 'member', 'senha-errada');
  await expect(member.getByText('E-mail, nome de usuário ou senha incorretos.')).toBeVisible();
  await member.getByLabel('Senha', { exact: true }).fill(password);
  await member.getByRole('button', { name: 'Entrar', exact: true }).click();
  await expect(member).toHaveURL((url) => url.pathname === '/', { timeout: 20000 });

  await signIn(page, 'admin');
  await expect(page).toHaveURL((url) => url.pathname === '/', { timeout: 20000 });
  await page.goto('/admin/acessos');
  // Quem acabou de usar o site aparece em "Online agora", e abre a ficha dali também.
  const online = page.getByRole('list', { name: 'Contas online' });
  await expect(online.getByRole('button')).toHaveCount(2);
  await expect(online).toContainText('@member_test');
  await expect(online).toContainText('@admin_test');
  await expect(page.getByText('2 agora · 2 nas últimas 24 h')).toBeVisible();
  await page.getByLabel('Buscar conta').fill('member@integ');
  await page.getByRole('list', { name: 'Contas encontradas' }).getByRole('button').first().click();
  await expect(page).toHaveURL(/conta=\d+/);
  await expect(page.getByRole('heading', { level: 2 })).toBeVisible();
  const history = page.locator('table');
  await expect(history).toBeVisible();
  await expect(history.getByRole('row')).toHaveCount(3);
  await expect(history.getByRole('row').nth(1)).toContainText('Entrou');
  await expect(history.getByRole('row').nth(2)).toContainText('Senha errada ou conta suspensa');
  await expect(page.getByRole('heading', { name: /Sessões abertas · 1/ })).toBeVisible();

  await page.getByRole('button', { name: 'Encerrar todas' }).click();
  const dialog = page.getByRole('dialog');
  await dialog.getByLabel('Motivo').fill('Conta invadida, pedido da dona');
  await dialog.getByRole('button', { name: 'Encerrar sessões' }).click();
  await expect(page.getByText('Sessões encerradas.')).toBeVisible();
  await expect(page.getByRole('heading', { name: /Sessões abertas · 0/ })).toBeVisible();
  await expect(history.getByRole('row').nth(1)).toContainText(
    'Sessões encerradas pela administração',
  );

  // A conta investigada sai na próxima ação.
  await member.reload();
  await expect(member).toHaveURL(/entrar/, { timeout: 20000 });

  // Quem não é admin não chega à tela.
  await signIn(member, 'owner');
  await expect(member).toHaveURL((url) => url.pathname === '/', { timeout: 20000 });
  await member.goto('/admin/acessos');
  await expect(member).toHaveURL((url) => url.pathname === '/');
});
