import { expect, test } from '@playwright/test';
import { seedBrowser } from './setup';
import { browserOrigin } from './environment';

test('páginas revisadas preservam conteúdo e foco de 320 px ao desktop', async ({ page }) => {
  test.setTimeout(180000);
  const fixtures = seedBrowser();
  await page.goto('/entrar');
  await page.getByLabel('E-mail', { exact: true }).fill('owner@integration.example.test');
  await page.getByLabel('Senha', { exact: true }).fill('integration-password123');
  await page.getByRole('button', { name: 'Entrar', exact: true }).click();
  await expect(page).toHaveURL(/\/inicio$/);
  const response = await page.request.get(`/api/v1/anime/lists/${fixtures.list_id}`, {
    headers: { Accept: 'application/json', Origin: browserOrigin },
  });
  expect(response.ok()).toBe(true);
  const entry = (await response.json()).data;
  const routes = [
    ['/inicio', 'O que você ama fala por você.'],
    ['/minha-lista', 'Meu espaço, minhas regras.'],
    [`/franquias/${entry.franchise_id}`, 'Integration anime'],
  ];
  for (const width of [320, 390, 768, 1024, 1440]) {
    await page.setViewportSize({ width, height: 900 });
    for (const [path, title] of routes) {
      await page.goto(path!);
      await expect(page.getByRole('heading', { name: title!, exact: true })).toBeVisible();
      if (path !== '/inicio')
        await expect(
          page.getByText('Integration anime', { exact: true }).filter({ visible: true }).first(),
        ).toBeVisible();
      expect(
        await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth),
        path,
      ).toBe(true);
      if (path?.startsWith('/franquias/')) {
        await expect(
          page.getByRole('button', { name: 'Editar minha lista', exact: true }),
        ).toBeVisible();
        await expect(
          page.getByRole('button', { name: 'Adicionar à minha lista', exact: true }),
        ).toHaveCount(0);
      }
      if (path === '/minha-lista')
        await expect(page.locator('.library-score:visible')).toBeVisible();
      if (width === 1440 || width === 390)
        await page.screenshot({
          path: `test-results/revision-${title!.toLowerCase().replaceAll(' ', '-')}-${width}-light.png`,
          fullPage: true,
        });
    }
  }
  await page.evaluate(() => localStorage.setItem('favespace.appearance', 'dark'));
  for (const width of [320, 390, 768, 1024, 1440]) {
    await page.setViewportSize({ width, height: 900 });
    for (const [path, title] of routes) {
      await page.goto(path!);
      await expect(page.getByRole('heading', { name: title!, exact: true })).toBeVisible();
      await expect(page.locator('html')).toHaveAttribute('data-theme', 'dark');
      expect(
        await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth),
        path,
      ).toBe(true);
      if (width === 1440 || width === 390)
        await page.screenshot({
          path: `test-results/revision-${title!.toLowerCase().replaceAll(' ', '-')}-${width}-dark.png`,
          fullPage: true,
        });
    }
  }
  await page.goto('/minha-lista');
  const options = page.getByRole('button', { name: 'Opções de Integration anime', exact: true });
  await options.click();
  const edit = page.getByRole('menuitem', { name: 'Editar Integration anime', exact: true });
  await edit.focus();
  await page.keyboard.press('Enter');
  await expect(page.getByRole('dialog')).toBeVisible();
  await page.keyboard.press('Escape');
  await expect(page.getByRole('dialog')).not.toBeVisible();
  await expect(options).toBeFocused();
});

test('nota de franquia concluída usa PATCH parcial e protege a review atual', async ({ page }) => {
  const fixtures = seedBrowser();
  await page.goto('/entrar');
  await page.getByLabel('E-mail', { exact: true }).fill('owner@integration.example.test');
  await page.getByLabel('Senha', { exact: true }).fill('integration-password123');
  await page.getByRole('button', { name: 'Entrar', exact: true }).click();
  await expect(page).toHaveURL(/\/inicio$/);
  const cookie = (await page.context().cookies()).find((item) => item.name === 'XSRF-TOKEN');
  const completion = await page.request.patch(`/api/v1/anime/lists/${fixtures.list_id}`, {
    headers: {
      Accept: 'application/json',
      Origin: browserOrigin,
      'X-XSRF-TOKEN': decodeURIComponent(cookie!.value),
    },
    data: { status_id: fixtures.completed_status_id },
  });
  expect(completion.ok()).toBe(true);
  let patch: Record<string, unknown> | undefined;
  page.on('request', (request) => {
    if (
      request.method() === 'PATCH' &&
      request.url().endsWith(`/api/v1/anime/lists/${fixtures.list_id}`)
    )
      patch = request.postDataJSON();
  });
  const response = await page.request.get(`/api/v1/anime/lists/${fixtures.list_id}`, {
    headers: { Accept: 'application/json', Origin: browserOrigin },
  });
  expect(response.ok()).toBe(true);
  const { data: entry } = await response.json();
  await page.goto(`/franquias/${entry.franchise_id}`);
  await page.getByRole('button', { name: 'Editar minha lista', exact: true }).click();
  await page.getByLabel('Nota pessoal', { exact: true }).fill('7.7');
  await page.getByRole('button', { name: 'Salvar', exact: true }).click();
  await expect(page.getByRole('dialog')).not.toBeVisible();
  expect(patch).toEqual({ score: 7.7 });
  await page.getByRole('tab', { name: 'Minha resenha', exact: true }).click();
  await expect(page.getByText('Initial opinion', { exact: true })).toBeVisible();
});
