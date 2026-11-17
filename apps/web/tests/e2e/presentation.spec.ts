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
    ['/explorar', 'Explorar'],
    ['/minha-lista', 'Minha lista'],
    [`/franquias/${entry.franchise_id}`, 'Franquia'],
    [`/perfil/${fixtures.owner_id}`, 'Perfil'],
  ];
  for (const width of [320, 390, 768, 1440]) {
    await page.setViewportSize({ width, height: 900 });
    for (const [path, title] of routes) {
      await page.goto(path!);
      await expect(page.getByRole('heading', { name: title!, exact: true })).toBeVisible();
      await expect(
        page.getByText('Integration anime', { exact: true }).filter({ visible: true }).first(),
      ).toBeVisible();
      expect(
        await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth),
        path,
      ).toBe(true);
      if (path === '/minha-lista')
        await expect(page.locator('.library-score:visible')).toBeVisible();
      if (width === 1440 || width === 390)
        await page.screenshot({
          path: `test-results/revision-${title!.toLowerCase().replaceAll(' ', '-')}-${width}-light.png`,
          fullPage: true,
        });
    }
  }
  await page.goto('/configuracoes?aba=aparencia');
  await page.getByLabel('Tema', { exact: true }).selectOption('dark');
  for (const [path, title] of routes) {
    await page.goto(path!);
    await expect(page.getByRole('heading', { name: title!, exact: true })).toBeVisible();
    await expect(
      page.getByText('Integration anime', { exact: true }).filter({ visible: true }).first(),
    ).toBeVisible();
    await page.screenshot({
      path: `test-results/revision-${title!.toLowerCase().replaceAll(' ', '-')}-dark.png`,
      fullPage: true,
    });
  }
  await page.goto('/minha-lista');
  const edit = page.getByRole('button', { name: 'Editar Integration anime', exact: true });
  await edit.focus();
  await page.keyboard.press('Enter');
  await expect(page.getByRole('dialog')).toBeVisible();
  await page.keyboard.press('Escape');
  await expect(page.getByRole('dialog')).not.toBeVisible();
  await expect(edit).toBeFocused();
});

test('nota de franquia concluída usa PATCH parcial e protege a review atual', async ({ page }) => {
  const fixtures = seedBrowser();
  await page.goto('/entrar');
  await page.getByLabel('E-mail', { exact: true }).fill('owner@integration.example.test');
  await page.getByLabel('Senha', { exact: true }).fill('integration-password123');
  await page.getByRole('button', { name: 'Entrar', exact: true }).click();
  await expect(page).toHaveURL(/\/inicio$/);
  const cookie = (await page.context().cookies()).find((item) => item.name === 'XSRF-TOKEN');
  const response = await page.request.patch(`/api/v1/anime/lists/${fixtures.list_id}`, {
    headers: {
      Accept: 'application/json',
      Origin: browserOrigin,
      'X-XSRF-TOKEN': decodeURIComponent(cookie!.value),
    },
    data: { status_id: fixtures.completed_status_id },
  });
  expect(response.ok()).toBe(true);
  let patch: Record<string, unknown> | undefined;
  page.on('request', (request) => {
    if (
      request.method() === 'PATCH' &&
      request.url().endsWith(`/api/v1/anime/lists/${fixtures.list_id}`)
    )
      patch = request.postDataJSON();
  });
  await page.goto(`/listas/${fixtures.list_id}`);
  await page.getByRole('button', { name: 'Atualizar lista', exact: true }).click();
  await page.getByLabel('Nota pessoal', { exact: true }).fill('7.7');
  await page.getByRole('button', { name: 'Salvar', exact: true }).click();
  await expect(page.getByRole('dialog')).not.toBeVisible();
  expect(patch).toEqual({ score: 7.7 });
  await expect(page.getByText('Initial opinion', { exact: true })).toBeVisible();
  await page.getByRole('button', { name: 'Histórico da franquia', exact: true }).click();
  await expect(page.getByRole('button', { name: 'Excluir versão', exact: true })).toBeDisabled();
});
