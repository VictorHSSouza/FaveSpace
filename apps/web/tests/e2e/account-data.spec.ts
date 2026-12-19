import { expect, test, type Page } from '@playwright/test';
import { seedBrowser } from './setup';

async function signIn(page: Page) {
  await page.goto('/entrar');
  await page
    .getByLabel('E-mail ou nome de usuário', { exact: true })
    .fill('member@integration.example.test');
  await page.getByLabel('Senha', { exact: true }).fill('integration-password123');
  await page.getByRole('button', { name: 'Entrar', exact: true }).click();
  await expect(page).toHaveURL((url) => url.pathname === '/', { timeout: 20000 });
}

test('baixar meus dados e excluir a conta, com volta dentro do prazo', async ({ page }) => {
  seedBrowser();
  await signIn(page);
  await page.goto('/configuracoes/conta');

  // Baixar meus dados: prepara o .zip e oferece o download.
  await page.getByRole('button', { name: 'Preparar arquivo' }).click();
  const download = page.getByRole('link', { name: 'Baixar arquivo' });
  await expect(download).toBeVisible();
  const [file] = await Promise.all([page.waitForEvent('download'), download.click()]);
  expect(file.suggestedFilename()).toMatch(/^favespace-dados-\d{4}-\d{2}-\d{2}\.zip$/);

  // Excluir: só libera com a senha e a frase.
  await page.getByRole('button', { name: 'Excluir conta' }).click();
  const dialog = page.getByRole('dialog', { name: 'Excluir conta' });
  const confirm = dialog.getByRole('button', { name: 'Excluir conta' });
  await dialog.getByLabel('Senha', { exact: true }).fill('integration-password123');
  await expect(confirm).toBeDisabled();
  await dialog.getByLabel(/Digite/).fill('excluir minha conta');
  await confirm.click();
  await expect(page).toHaveURL(/\/entrar/);
  await expect(page.getByText(/Sua conta será apagada em/)).toBeVisible();

  // Entrar de novo cancela.
  await signIn(page);
  await expect(
    page.getByText('A exclusão da sua conta foi cancelada.', { exact: false }),
  ).toBeVisible();
});
