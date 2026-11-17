import { expect, test } from '@playwright/test';
import { seedBrowser } from './setup';

for (const viewport of [
  { name: 'tabela no desktop', width: 1600 },
  { name: 'lista no celular', width: 390 },
]) {
  test(`${viewport.name}: linha, teclado, nova aba e ações independentes`, async ({
    page,
    context,
  }) => {
    const fixtures = seedBrowser();
    await page.setViewportSize({ width: viewport.width, height: 1000 });
    await page.goto('/entrar');
    await page.getByLabel('E-mail', { exact: true }).fill('owner@integration.example.test');
    await page.getByLabel('Senha', { exact: true }).fill('integration-password123');
    await page.getByRole('button', { name: 'Entrar', exact: true }).click();
    await expect(page).toHaveURL(/\/inicio$/);
    await page.goto('/minha-lista');
    const row = page.locator('.library-row:visible');
    const table = page.getByRole('table', { name: 'Franquias da minha lista', exact: true });
    if (viewport.width === 1600) {
      await expect(table).toBeVisible();
      await expect(table.getByRole('columnheader')).toHaveCount(7);
      for (const name of ['Posição', 'Capa', 'Obra', 'Status', 'Nota', 'Tier', 'Ações'])
        await expect(table.getByRole('columnheader', { name, exact: true })).toBeVisible();
      await expect(table.getByRole('columnheader', { name: 'Progresso', exact: true })).toHaveCount(
        0,
      );
      await expect(row.locator('td').nth(0)).toHaveText('01');
      await expect(row.locator('td').nth(1).locator('.cover')).toHaveCount(1);
      await expect(row.getByRole('rowheader').locator('.cover')).toHaveCount(0);
      await expect(row.locator('td').nth(4)).toContainText('Não disponível');
      await expect(table.getByRole('rowheader')).toHaveCount(1);
      await expect(
        page.getByRole('list', { name: 'Franquias da minha lista', exact: true }),
      ).not.toBeVisible();
    } else {
      await expect(table).not.toBeVisible();
      await expect(
        page.getByRole('list', { name: 'Franquias da minha lista', exact: true }),
      ).toBeVisible();
    }
    await expect(row.locator('.library-status')).toBeVisible();
    await expect(row.locator('.library-score')).toBeVisible();
    await expect(row.getByTitle('Classificação por tier ainda não disponível')).toBeVisible();
    const details = page.getByRole('link', { name: 'Ver lista de Integration anime', exact: true });
    await expect(details).toHaveCount(1);
    await expect(details).toBeVisible();
    const bounds = (await row.boundingBox())!;
    await page.mouse.click(bounds.x + bounds.width * 0.65, bounds.y + bounds.height - 8);
    await expect(page).toHaveURL(new RegExp(`/listas/${fixtures.list_id}$`));
    await page.goto('/minha-lista');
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
    await expect(page).toHaveURL(/\/minha-lista$/);
    const middleBounds = (await row.boundingBox())!;
    const [middleTab] = await Promise.all([
      context.waitForEvent('page'),
      page.mouse.click(
        middleBounds.x + middleBounds.width * 0.65,
        middleBounds.y + middleBounds.height - 8,
        { button: 'middle' },
      ),
    ]);
    await expect(middleTab).toHaveURL(new RegExp(`/listas/${fixtures.list_id}$`));
    await middleTab.close();
    const edit = page.getByRole('button', { name: 'Editar Integration anime', exact: true });
    await edit.click();
    await expect(page.getByRole('dialog')).toBeVisible();
    await expect(page).toHaveURL(/\/minha-lista$/);
    await page.keyboard.press('Escape');
    await expect(edit).toBeFocused();
    await edit.click();
    await expect(page.getByRole('dialog')).toBeVisible();
    await page.setViewportSize({ width: viewport.width === 1600 ? 390 : 1600, height: 1000 });
    await expect(page.getByRole('dialog')).toBeVisible();
    await page.keyboard.press('Escape');
    await expect(edit).toBeFocused();
    await page.setViewportSize({ width: viewport.width, height: 1000 });
    await row.getByRole('link', { name: 'Ver review', exact: true }).click();
    await expect(page).toHaveURL(/\/reviews\/franchise\/\d+$/);
    await expect(page.getByText('Initial opinion', { exact: true })).toBeVisible();
  });
}
