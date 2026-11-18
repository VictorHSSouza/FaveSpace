import { expect, test } from '@playwright/test';
import { seedBrowser } from './setup';

test('menu lateral recolhe, mantém ações e foco e respeita os layouts menores', async ({
  page,
}) => {
  seedBrowser();
  await page.setViewportSize({ width: 1440, height: 1000 });
  await page.goto('/entrar');
  const favicon = await page.locator('link[rel="icon"]').getAttribute('href');
  expect(favicon).toBe('/favicon.svg?v=2');
  const iconResponse = await page.request.get(favicon!);
  expect(iconResponse.ok()).toBe(true);
  expect(await iconResponse.text()).toContain('#b7f35b');
  await page.getByLabel('E-mail', { exact: true }).fill('owner@integration.example.test');
  await page.getByLabel('Senha', { exact: true }).fill('integration-password123');
  await page.getByRole('button', { name: 'Entrar', exact: true }).click();
  await expect(page).toHaveURL(/\/inicio$/);
  const sidebar = page.locator('.sidebar');
  const main = page.locator('.page-column');
  const navigation = page.getByRole('navigation', { name: 'Principal', exact: true });
  const collapse = page.getByRole('button', { name: 'Recolher menu lateral', exact: true });
  await expect(collapse).toHaveAttribute('aria-expanded', 'true');
  const expandedWidth = (await main.boundingBox())!.width;
  await collapse.focus();
  await page.keyboard.press('Enter');
  const expand = page.getByRole('button', { name: 'Expandir menu lateral', exact: true });
  await expect(expand).toHaveAttribute('aria-expanded', 'false');
  await expect(expand).toBeFocused();
  expect((await sidebar.boundingBox())!.width).toBe(74);
  expect((await main.boundingBox())!.width).toBeGreaterThan(expandedWidth);
  const library = navigation.getByRole('link', { name: 'Minha lista', exact: true });
  await expect(library).toHaveAttribute('title', 'Minha lista');
  await expect(library.locator('span')).not.toBeVisible();
  await expect(sidebar.getByRole('link', { name: 'Atualizar lista', exact: true })).toBeVisible();
  await expect(sidebar.getByRole('button', { name: 'Sair da conta', exact: true })).toBeVisible();
  await library.focus();
  await page.keyboard.press('Enter');
  await expect(page).toHaveURL(/\/minha-lista$/);
  await expect(expand).toBeVisible();
  await expect(page.locator('.library-row:visible')).toHaveCount(1);
  for (const width of [1050, 900, 760, 491, 490, 320]) {
    await page.setViewportSize({ width, height: 1000 });
    expect(
      await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth),
      `${width}px`,
    ).toBe(true);
    if (width <= 760) await expect(expand).not.toBeVisible();
    if (width <= 490) {
      await expect(sidebar).not.toBeVisible();
      await expect(page.getByRole('navigation', { name: 'Principal no celular' })).toBeVisible();
    }
  }
  await page.setViewportSize({ width: 1440, height: 1000 });
  await expand.focus();
  await page.keyboard.press('Space');
  await expect(collapse).toBeFocused();
  await expect(collapse).toHaveAttribute('aria-expanded', 'true');
  await expect(library.locator('span')).toBeVisible();
  expect((await sidebar.boundingBox())!.width).toBeGreaterThan(74);
});
