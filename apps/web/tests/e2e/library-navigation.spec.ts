import { expect, test } from '@playwright/test';
import { seedBrowser } from './setup';

test('linha abre detalhes por espaço vazio ou teclado e mantém edição e review independentes', async ({
  page,
  context,
}) => {
  const fixtures = seedBrowser();
  await page.goto('/entrar');
  await page.getByLabel('E-mail', { exact: true }).fill('owner@integration.example.test');
  await page.getByLabel('Senha', { exact: true }).fill('integration-password123');
  await page.getByRole('button', { name: 'Entrar', exact: true }).click();
  await expect(page).toHaveURL(/\/inicio$/);
  await page.goto('/minha-lista');
  const row = page.locator('.library-row');
  const details = page.getByRole('link', { name: 'Ver lista de Integration anime', exact: true });
  await expect(details).toBeVisible();
  const bounds = (await row.boundingBox())!;
  await page.mouse.click(bounds.x + bounds.width * 0.65, bounds.y + bounds.height - 8);
  await expect(page).toHaveURL(new RegExp(`/listas/${fixtures.list_id}$`));
  await page.goto('/minha-lista');
  await details.focus();
  await page.keyboard.press('Enter');
  await expect(page).toHaveURL(new RegExp(`/listas/${fixtures.list_id}$`));
  await page.goto('/minha-lista');
  const [tab] = await Promise.all([
    context.waitForEvent('page'),
    details.click({ modifiers: [process.platform === 'darwin' ? 'Meta' : 'Control'] }),
  ]);
  await expect(tab).toHaveURL(new RegExp(`/listas/${fixtures.list_id}$`));
  await tab.close();
  await expect(page).toHaveURL(/\/minha-lista$/);
  const edit = page.getByRole('button', { name: 'Editar Integration anime', exact: true });
  await edit.click();
  await expect(page.getByRole('dialog')).toBeVisible();
  await expect(page).toHaveURL(/\/minha-lista$/);
  await page.keyboard.press('Escape');
  await expect(edit).toBeFocused();
  await row.getByRole('link', { name: 'Ver review', exact: true }).click();
  await expect(page).toHaveURL(/\/reviews\/franchise\/\d+$/);
  await expect(page.getByText('Initial opinion', { exact: true })).toBeVisible();
});
