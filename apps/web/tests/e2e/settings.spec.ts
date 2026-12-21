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

const home = (page: Page) =>
  expect(page).toHaveURL((url) => url.pathname === '/', { timeout: 20000 });

test('configurações: seções, tema e bloqueio de pessoas', async ({ page }) => {
  const fixtures = seedBrowser();
  await signIn(page, 'member');
  await home(page);

  // No computador, abre direto na primeira seção, com o menu ao lado.
  await page.getByRole('link', { name: 'Configurações' }).click();
  await expect(page).toHaveURL(/configuracoes\/conta$/);
  await expect(page.getByRole('heading', { name: 'Conta' })).toBeVisible();
  await expect(page.getByRole('button', { name: 'Trocar e-mail' })).toBeVisible();

  const menu = page.getByRole('navigation', { name: 'Seções das configurações' });
  await menu.getByRole('link', { name: 'Aparência e aplicativo' }).click();
  await page.getByRole('radio', { name: 'Escuro' }).check();
  await expect(page.locator('html')).toHaveClass(/dark/);
  await page.reload();
  await expect(page.getByRole('radio', { name: 'Escuro' })).toBeChecked();
  await page.getByRole('radio', { name: 'Igual ao aparelho' }).check();
  await expect(page.locator('html')).not.toHaveClass(/dark/);

  // Bloquear pelo perfil: some o que a pessoa publica, e ela entra na lista.
  await page.goto(`/perfil/${fixtures.owner_id}`);
  const name = (await page.getByRole('heading', { level: 1 }).textContent())!.trim();
  const menuButton = page.getByRole('button', { name: `Mais opções de ${name}` });
  await menuButton.click();
  await page.getByRole('menuitem', { name: 'Bloquear' }).click();
  await page.getByRole('dialog').getByRole('button', { name: 'Bloquear', exact: true }).click();
  await expect(page.getByText(`Você bloqueou ${name}. Vocês não veem`)).toBeVisible();
  await expect(page.getByRole('button', { name: 'Mensagem' })).toHaveCount(0);

  await page.goto('/configuracoes/privacidade');
  await page.getByRole('button', { name: `Desbloquear ${name}` }).click();
  await expect(page.getByText('Você não bloqueou ninguém.')).toBeVisible();
  await page.goto(`/perfil/${fixtures.owner_id}`);
  await expect(menuButton).toBeVisible();

  // No celular, /configuracoes é uma lista, e cada seção volta para ela.
  await page.setViewportSize({ width: 375, height: 740 });
  await page.goto('/configuracoes');
  await menu.getByRole('link', { name: /Spoilers/ }).click();
  await expect(page.getByRole('switch', { name: /Mostrar spoilers sem aviso/ })).toBeVisible();
  await expect(menu).toBeHidden();
  await page.locator('#conteudo').getByRole('link', { name: 'Configurações' }).click();
  await expect(menu).toBeVisible();
  await expect(page).toHaveURL(/configuracoes$/);
});

test('trocar a senha e sair de todos os aparelhos encerram as outras sessões', async ({
  browser,
}) => {
  seedBrowser();
  const page = await (await browser.newContext()).newPage();
  const other = await (await browser.newContext()).newPage();
  await signIn(page, 'member');
  await home(page);
  await signIn(other, 'member');
  await home(other);

  const change = async (from: string, to: string) => {
    await page.goto('/configuracoes/conta');
    await page.getByRole('button', { name: 'Trocar senha' }).click();
    const dialog = page.getByRole('dialog', { name: 'Trocar senha' });
    await dialog.getByLabel('Senha atual').fill('senha-errada-123');
    await dialog.getByLabel('Nova senha', { exact: true }).fill(to);
    await dialog.getByLabel('Confirmar nova senha').fill(to);
    await dialog.getByRole('button', { name: 'Trocar senha' }).click();
    await expect(dialog.getByText('Senha atual incorreta.')).toBeVisible();
    await dialog.getByLabel('Senha atual').fill(from);
    await dialog.getByRole('button', { name: 'Trocar senha' }).click();
    await expect(page.getByText('Senha trocada. Entre com a senha nova.')).toBeVisible();
    await expect(page).toHaveURL(/entrar/);
  };
  await change(password, 'integration-password456');
  await other.goto('/biblioteca');
  await expect(other).toHaveURL(/entrar/);

  await signIn(page, 'member', 'integration-password456');
  await home(page);
  await signIn(other, 'member', 'integration-password456');
  await home(other);
  await page.goto('/configuracoes/conta');
  await page.getByRole('button', { name: 'Sair de todos' }).click();
  await page.getByRole('dialog').getByRole('button', { name: 'Sair de todos' }).click();
  await expect(page.getByText('Sua conta saiu de todos os aparelhos.')).toBeVisible();
  await other.goto('/biblioteca');
  await expect(other).toHaveURL(/entrar/);
});
