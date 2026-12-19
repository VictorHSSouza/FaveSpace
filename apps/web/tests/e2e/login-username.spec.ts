import { expect, test } from '@playwright/test';
import { seedBrowser } from './setup';

test('entrar com @nome de usuário; o erro não diz o que estava errado', async ({ page }) => {
  seedBrowser();
  await page.goto('/entrar');
  const login = page.getByLabel('E-mail ou nome de usuário', { exact: true });
  await expect(login).toHaveAttribute('autocomplete', 'username');

  await login.fill('@ninguem_aqui');
  await page.getByLabel('Senha', { exact: true }).fill('integration-password123');
  await page.getByRole('button', { name: 'Entrar', exact: true }).click();
  await expect(page.getByText('E-mail, nome de usuário ou senha incorretos.')).toBeVisible();

  // "Esqueci minha senha" não leva um nome de usuário para o campo de e-mail.
  await page.getByRole('button', { name: 'Esqueci minha senha' }).click();
  await expect(page.getByLabel('E-mail', { exact: true })).toHaveValue('');
  await page.getByRole('button', { name: '← Voltar para o login' }).click();

  await page.getByLabel('E-mail ou nome de usuário', { exact: true }).fill('@Member_Test');
  await page.getByLabel('Senha', { exact: true }).fill('integration-password123');
  await page.getByRole('button', { name: 'Entrar', exact: true }).click();
  await expect(page).toHaveURL((url) => url.pathname === '/', { timeout: 20000 });
});
