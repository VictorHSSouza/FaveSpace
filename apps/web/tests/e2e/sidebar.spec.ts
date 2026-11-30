import { expect, test, type Page } from '@playwright/test';
import { seedBrowser } from './setup';

async function login(page: Page) {
  seedBrowser();
  await page.goto('/entrar');
  await page.getByLabel('E-mail', { exact: true }).fill('owner@integration.example.test');
  await page.getByLabel('Senha', { exact: true }).fill('integration-password123');
  await page.getByRole('button', { name: 'Entrar', exact: true }).click();
  await expect(page).toHaveURL(/\/inicio$/);
}

test('menu desktop conserva foco, ações e preferência entre páginas e reload', async ({ page }) => {
  await page.setViewportSize({ width: 1440, height: 1000 });
  await login(page);
  const sidebar = page.locator('.sidebar');
  const collapse = page.getByRole('button', { name: 'Recolher menu lateral', exact: true });
  await expect(collapse).toHaveAttribute('aria-expanded', 'true');
  await expect.poll(async () => (await sidebar.boundingBox())!.width).toBe(250);
  const expandedWidth = (await page.locator('#main').boundingBox())!.width;
  await collapse.focus();
  await page.keyboard.press('Enter');
  const expand = page.getByRole('button', { name: 'Expandir menu lateral', exact: true });
  await expect(expand).toBeFocused();
  await expect(expand).toHaveAttribute('aria-expanded', 'false');
  await expect.poll(async () => (await sidebar.boundingBox())!.width).toBe(72);
  expect((await page.locator('#main').boundingBox())!.width).toBeGreaterThan(expandedWidth);
  const library = sidebar.getByRole('link', { name: 'Minha lista', exact: true });
  await expect(library).toHaveAttribute('title', 'Minha lista');
  await expect(library.locator('span')).toHaveClass('sr-only');
  await expect(sidebar.getByRole('button', { name: 'Sair da conta', exact: true })).toBeVisible();
  await library.click();
  await expect(page).toHaveURL(/\/minha-lista$/);
  await page.reload();
  await expect(expand).toBeVisible();
  await expand.focus();
  await page.keyboard.press('Space');
  await expect(collapse).toBeFocused();
  await expect(library.locator('span')).not.toHaveClass('sr-only');
});

for (const width of [320, 390, 768]) {
  test(`gaveta acessível e sem cortes em ${width}px`, async ({ page }) => {
    await page.setViewportSize({ width, height: 900 });
    await login(page);
    const open = page.getByRole('button', { name: 'Abrir menu', exact: true });
    await expect(page.locator('.sidebar')).not.toBeVisible();
    await open.focus();
    await page.keyboard.press('Enter');
    const drawer = page.getByRole('dialog', { name: 'Navegação', exact: true });
    await expect(drawer).toBeVisible();
    expect(await page.evaluate(() => document.activeElement?.closest('dialog') !== null)).toBe(
      true,
    );
    await page.keyboard.press('Escape');
    await expect(drawer).not.toBeVisible();
    await expect(open).toBeFocused();
    await open.click();
    await drawer.getByRole('link', { name: 'Minha lista', exact: true }).click();
    await expect(page).toHaveURL(/\/minha-lista$/);
    await expect(drawer).not.toBeVisible();
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(
      true,
    );
    await open.click();
    await page.mouse.click(width - 5, 200);
    await expect(drawer).not.toBeVisible();
    await expect(open).toBeFocused();
    await page.setViewportSize({ width: 1024, height: 900 });
    await expect(page.locator('.sidebar')).toBeVisible();
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(
      true,
    );
  });
}
