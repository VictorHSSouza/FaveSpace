import { expect, test } from '@playwright/test';
import { seedBrowser } from './setup';
for (const width of [320, 1440]) {
  test(`três modos preservam consulta, links nativos e foco em ${width}px`, async ({
    page,
    context,
  }) => {
    const fixtures = seedBrowser();
    await page.setViewportSize({ width, height: 1000 });
    await page.goto('/entrar');
    await page.getByLabel('E-mail', { exact: true }).fill('owner@integration.example.test');
    await page.getByLabel('Senha', { exact: true }).fill('integration-password123');
    await page.getByRole('button', { name: 'Entrar', exact: true }).click();
    await expect(page).toHaveURL(/\/inicio$/);
    await page.goto('/minha-lista');
    const row = page.locator('.library-row');
    const details = row.getByRole('link', { name: 'Ver lista de Integration anime', exact: true });
    await expect(row).toHaveCount(1);
    let requests = 0;
    page.on('request', (req) => {
      if (new URL(req.url()).pathname === '/api/v1/anime/lists') requests++;
    });
    for (const label of ['diário', 'por avaliações', 'compacta']) {
      const view = page.getByRole('button', { name: `Visualização ${label}`, exact: true });
      await view.click();
      await expect(view).toHaveAttribute('aria-pressed', 'true');
      await expect(row.locator('.library-status')).toBeVisible();
      await expect(row.locator('.library-score')).toContainText('Sem nota');
      await expect(details).toHaveCount(1);
      if (label === 'diário')
        await expect(row.getByText('Initial opinion', { exact: true })).toBeVisible();
      expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(
        true,
      );
    }
    expect(requests).toBe(0);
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
    const [middle] = await Promise.all([
      context.waitForEvent('page'),
      details.click({ button: 'middle' }),
    ]);
    await expect(middle).toHaveURL(new RegExp(`/listas/${fixtures.list_id}$`));
    await middle.close();
    const bounds = (await details.boundingBox())!;
    await page.mouse.click(bounds.x + bounds.width * 0.7, bounds.y + bounds.height - 5);
    await expect(page).toHaveURL(new RegExp(`/listas/${fixtures.list_id}$`));
    await page.goto('/minha-lista');
    const options = page.getByRole('button', { name: 'Opções de Integration anime', exact: true });
    await options.click();
    await page.getByRole('menuitem', { name: 'Editar Integration anime', exact: true }).click();
    await expect(page.getByRole('dialog')).toBeVisible();
    await expect(page).toHaveURL(/\/minha-lista$/);
    await page.keyboard.press('Escape');
    await expect(options).toBeFocused();
    await options.click();
    await page.keyboard.press('Home');
    await page.keyboard.press('Enter');
    await expect(page.getByRole('dialog')).toBeVisible();
    await page.setViewportSize({ width: width === 320 ? 1440 : 320, height: 1000 });
    await expect(page.getByRole('dialog')).toBeVisible();
    await page.keyboard.press('Escape');
    await expect(options).toBeFocused();
    await page.getByRole('button', { name: 'Visualização diário', exact: true }).click();
    await page.reload();
    await expect(
      page.getByRole('button', { name: 'Visualização diário', exact: true }),
    ).toHaveAttribute('aria-pressed', 'true');
    await row.getByRole('link', { name: 'Ver review', exact: true }).click();
    await expect(page).toHaveURL(/\/reviews\/franchise\/\d+$/);
    await expect(page.getByText('Initial opinion', { exact: true })).toBeVisible();
  });
}
