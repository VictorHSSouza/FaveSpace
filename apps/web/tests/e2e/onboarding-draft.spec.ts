import { expect, test } from '@playwright/test';
import { confirmEmail, seedBrowser } from './setup';

const password = 'integration-password123';
const draftKeys = () =>
  Object.keys(localStorage).filter((key) => key.startsWith('favespace.onboarding-draft.'));

test('atualizar a página no meio da escolha inicial não perde os animes escolhidos', async ({
  page,
}) => {
  seedBrowser();
  await page.goto('/entrar?modo=cadastro');
  await page.getByLabel('Nome', { exact: true }).fill('Bia Rascunho');
  await page.getByLabel('Nome de usuário', { exact: true }).fill('bia_rascunho');
  await page.getByLabel('E-mail', { exact: true }).fill('bia@integration.example.test');
  await page.getByLabel('Senha', { exact: true }).fill(password);
  await page.getByLabel('Confirmar senha').fill(password);
  await expect(page.getByText('Disponível.')).toBeVisible();
  await page.getByLabel(/Tenho 13 anos ou mais/).check();
  await page.locator('form').getByRole('button', { name: 'Criar conta', exact: true }).click();

  // Conta nova espera o e-mail confirmado.
  await expect(page.getByRole('heading', { name: 'Confirme seu e-mail' })).toBeVisible({
    timeout: 20000,
  });
  confirmEmail('bia@integration.example.test');
  await page.getByRole('button', { name: 'Já confirmei' }).click();

  const dialog = page.getByRole('dialog', { name: 'Vamos montar o seu FaveSpace.' });
  await expect(dialog).toBeVisible({ timeout: 20000 });
  await dialog.getByLabel('Buscar um anime…').fill('Integration');
  // A lista se refaz enquanto a busca responde: marca cada capa e confere antes de seguir.
  for (const title of ['Integration anime', 'Integration sequel']) {
    const cover = dialog.locator('.cover-grid button').filter({ hasText: title });
    await expect(async () => {
      if ((await cover.getAttribute('aria-pressed')) !== 'true') await cover.click();
      await expect(cover).toHaveAttribute('aria-pressed', 'true', { timeout: 1000 });
    }).toPass({ timeout: 15000 });
  }
  await expect(dialog.getByText('2 escolhidos')).toBeVisible();

  await page.reload();
  await expect(dialog).toBeVisible({ timeout: 20000 });
  await expect(dialog.getByText('2 escolhidos')).toBeVisible();
  await dialog.getByLabel('Buscar um anime…').fill('Integration');
  await expect(dialog.locator('.cover-grid button[aria-pressed="true"]')).toHaveCount(2);

  // Pular encerra a escolha inicial e apaga o rascunho.
  await dialog.getByRole('button', { name: 'Pular por agora' }).click();
  await expect(dialog).toHaveCount(0);
  expect(await page.evaluate(draftKeys)).toEqual([]);
});
