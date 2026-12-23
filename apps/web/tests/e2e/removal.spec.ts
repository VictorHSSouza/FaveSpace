import { expect, test } from '@playwright/test';
import { seedBrowser } from './setup';

test('remover pelos três pontinhos pede confirmação e ainda dá para desfazer', async ({ page }) => {
  const fixtures = seedBrowser();
  await page.goto('/entrar');
  await page
    .getByLabel('E-mail ou nome de usuário', { exact: true })
    .fill('owner@integration.example.test');
  await page.getByLabel('Senha', { exact: true }).fill('integration-password123');
  await page.getByRole('button', { name: 'Entrar', exact: true }).click();
  await expect(page).toHaveURL((url) => url.pathname === '/', { timeout: 20000 });

  const menu = page.getByRole('button', { name: /^Mais opções de/ });
  const dialog = page.getByRole('dialog', { name: /^Remover/ });
  const ask = async (item: string) => {
    await menu.click();
    await page.getByRole('menuitem', { name: item, exact: true }).click();
    await expect(dialog).toBeVisible();
  };

  // Anime: "Cancelar" não muda nada.
  const entryPath = `/biblioteca/${fixtures.list_id}`;
  await page.goto(entryPath);
  await ask('Remover da biblioteca');
  await dialog.getByRole('button', { name: 'Cancelar' }).click();
  await expect(dialog).toBeHidden();
  await expect(page).toHaveURL(entryPath);

  // No formulário, desistir mantém aberto o que a pessoa estava escrevendo.
  await page.getByRole('button', { name: 'Editar avaliação', exact: true }).click();
  await page.locator('#entry-review').fill('Rascunho');
  await page.getByRole('button', { name: 'Remover da biblioteca' }).click();
  await dialog.getByRole('button', { name: 'Cancelar' }).click();
  await expect(page.locator('#entry-review')).toHaveValue('Rascunho');
  await page.getByRole('button', { name: 'Cancelar' }).click();

  // Confirmar remove; "Desfazer" traz de volta.
  await ask('Remover da biblioteca');
  await dialog.getByRole('button', { name: 'Remover', exact: true }).click();
  await expect(page).toHaveURL('/biblioteca');
  await page.getByRole('button', { name: 'Desfazer' }).click();
  await page.goto(entryPath);
  await expect(page.getByText('Na minha biblioteca')).toBeVisible();

  // Personagem: sem desfazer, a remoção chega à API.
  await page.goto(`/personagens/${fixtures.character_id}`);
  await page.getByRole('button', { name: 'Adicionar aos meus personagens' }).click();
  await page.getByRole('button', { name: 'Salvar', exact: true }).click();
  await expect(page.getByText('Nos meus personagens')).toBeVisible();
  await ask('Remover dos meus personagens');
  const deleted = page.waitForResponse((response) => response.request().method() === 'DELETE');
  await dialog.getByRole('button', { name: 'Remover', exact: true }).click();
  await expect(page.getByRole('button', { name: 'Adicionar aos meus personagens' })).toBeVisible();
  expect((await deleted).ok()).toBe(true);
  await page.reload();
  await expect(page.getByRole('button', { name: 'Adicionar aos meus personagens' })).toBeVisible();
});
