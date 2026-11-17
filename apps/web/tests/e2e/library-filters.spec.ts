import { expect, test } from '@playwright/test';
import { seedBrowser } from './setup';
import { browserOrigin } from './environment';

for (const width of [320, 1440]) {
  test(`busca e status preservam URL, foco e limpeza em ${width}px`, async ({ page }) => {
    const fixtures = seedBrowser();
    await page.setViewportSize({ width, height: 1000 });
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
    await page.goto('/minha-lista?editar=1');
    await expect(page.locator('.library-row:visible')).toHaveCount(1);
    await expect(
      page.getByText('Busca e filtro aplicados aos itens desta página.', { exact: true }),
    ).toBeVisible();
    const toolbar = page.getByRole('search', { name: 'Pesquisar na minha lista' });
    const search = toolbar.getByLabel('Pesquisar', { exact: true });
    const status = toolbar.getByLabel('Filtrar por status', { exact: true });
    let reads = 0;
    page.on('request', (request) => {
      if (new URL(request.url()).pathname === '/api/v1/anime/lists') reads++;
    });
    await search.fill('iNTEGRation');
    await expect.poll(() => new URL(page.url()).searchParams.get('q')).toBe('iNTEGRation');
    await expect(search).toBeFocused();
    await expect(page.locator('.library-row:visible')).toHaveCount(1);
    const selectedStatus = entry.status_id == null ? 'none' : String(entry.status_id);
    await status.selectOption(selectedStatus);
    await expect.poll(() => new URL(page.url()).searchParams.get('status_id')).toBe(selectedStatus);
    expect(reads).toBe(0);
    expect(new URL(page.url()).searchParams.get('editar')).toBe('1');
    await page.reload();
    await expect(search).toHaveValue('iNTEGRation');
    await expect(status).toHaveValue(selectedStatus);
    await expect(page.locator('.library-row:visible')).toHaveCount(1);
    await search.fill('zzzz_sem_resultado');
    await expect(
      page.getByText('Nenhuma obra encontrada nesta página', { exact: true }),
    ).toBeVisible();
    await expect(page.locator('.library-row:visible')).toHaveCount(0);
    await toolbar.getByRole('button', { name: 'Limpar filtros', exact: true }).click();
    await expect(search).toHaveValue('');
    await expect(status).toHaveValue('');
    await expect(page.locator('.library-row:visible')).toHaveCount(1);
    expect(new URL(page.url()).searchParams.has('q')).toBe(false);
    expect(new URL(page.url()).searchParams.has('status_id')).toBe(false);
    expect(new URL(page.url()).searchParams.get('editar')).toBe('1');
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(
      true,
    );
  });
}
