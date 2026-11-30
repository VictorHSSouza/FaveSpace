import { expect, test } from '@playwright/test';
import { seedBrowser } from './setup';
import { browserOrigin } from './environment';

test('campos compartilhados associam erros 422 sem perder o formulário', async ({ page }) => {
  seedBrowser();
  await page.goto('/cadastro');
  await page.getByLabel('Nome', { exact: true }).fill('Pessoa de teste');
  await page.getByLabel('E-mail', { exact: true }).fill('ui-validation@example.test');
  await page.getByLabel('Senha', { exact: true }).fill('integration-password123');
  await page.getByLabel('Confirme a senha', { exact: true }).fill('different-password123');
  const result = page.waitForResponse((response) => response.url().endsWith('/api/v1/register'));
  await page.getByRole('button', { name: 'Criar conta', exact: true }).click();
  expect((await result).status()).toBe(422);
  const password = page.getByLabel('Senha', { exact: true });
  await expect(password).toHaveAttribute('aria-invalid', 'true');
  const description = await password.getAttribute('aria-describedby');
  expect(description).toBeTruthy();
  await expect(page.locator(`[id="${description}"]`)).toHaveAttribute('role', 'alert');
  await expect(password).toHaveValue('integration-password123');
  await expect(page.getByRole('button', { name: 'Criar conta', exact: true })).toBeEnabled();
});

test('controle compartilhado preserva o tema', async ({ page }) => {
  seedBrowser();
  await page.goto('/entrar');
  await page.getByLabel('E-mail', { exact: true }).fill('owner@integration.example.test');
  await page.getByLabel('Senha', { exact: true }).fill('integration-password123');
  await page.getByRole('button', { name: 'Entrar', exact: true }).click();
  await expect(page).toHaveURL(/\/inicio$/);
  await page.getByRole('button', { name: 'Tema do sistema' }).click();
  await page.getByRole('button', { name: 'Tema claro' }).click();
  await expect(page.locator('html')).toHaveAttribute('data-theme', 'dark');
  await page.reload();
  await expect(page.locator('html')).toHaveAttribute('data-theme', 'dark');
});

test('controles mantêm fonte e alvos de toque adequados no celular', async ({ browser }) => {
  seedBrowser();
  const context = await browser.newContext({
    baseURL: browserOrigin,
    viewport: { width: 390, height: 844 },
    isMobile: true,
    hasTouch: true,
  });
  try {
    const page = await context.newPage();
    await page.goto('/entrar');
    const email = page.getByLabel('E-mail', { exact: true });
    await expect(email).toBeVisible();
    expect(
      await email.evaluate((element) => parseFloat(getComputedStyle(element).fontSize)),
    ).toBeGreaterThanOrEqual(16);
    const submit = await page.getByRole('button', { name: 'Entrar', exact: true }).boundingBox();
    expect(submit?.height).toBeGreaterThanOrEqual(44);
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(
      true,
    );
  } finally {
    await context.close();
  }
});
