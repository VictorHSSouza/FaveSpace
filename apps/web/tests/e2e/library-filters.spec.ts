import { expect, test } from '@playwright/test';
import { seedBrowser } from './setup';
import { browserOrigin } from './environment';

for (const width of [320, 1440]) {
  test(`busca, status e ordenação usam a API e preservam URL e foco em ${width}px`, async ({
    page,
  }) => {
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
    const toolbar = page.getByRole('search', { name: 'Pesquisar na minha lista' });
    const search = toolbar.getByLabel('Pesquisar', { exact: true });
    const status = toolbar.getByLabel('Filtrar por status', { exact: true });
    const sorting = page.getByRole('combobox', { name: 'Ordenar por', exact: true });
    await expect(sorting).toBeEnabled();
    await expect(sorting).toHaveValue('updated_at:desc');
    const searchResponse = page.waitForResponse((response) => {
      const url = new URL(response.url());
      return url.pathname === '/api/v1/anime/lists' && url.searchParams.get('q') === 'iNTEGRation';
    });
    await search.fill('iNTEGRation');
    expect((await searchResponse).ok()).toBe(true);
    await expect.poll(() => new URL(page.url()).searchParams.get('q')).toBe('iNTEGRation');
    await expect(search).toBeFocused();
    await expect(page.locator('.library-row:visible')).toHaveCount(1);
    const selectedStatus = entry.status_id == null ? 'none' : String(entry.status_id);
    const statusResponse = page.waitForResponse((response) => {
      const url = new URL(response.url());
      return (
        url.pathname === '/api/v1/anime/lists' &&
        url.searchParams.get('status_id') === selectedStatus
      );
    });
    await status.selectOption(selectedStatus);
    expect((await statusResponse).ok()).toBe(true);
    await expect.poll(() => new URL(page.url()).searchParams.get('status_id')).toBe(selectedStatus);
    expect(new URL(page.url()).searchParams.get('editar')).toBe('1');
    const sortResponse = page.waitForResponse((response) => {
      const url = new URL(response.url());
      return (
        url.pathname === '/api/v1/anime/lists' &&
        url.searchParams.get('sort') === 'score' &&
        url.searchParams.get('order') === 'asc'
      );
    });
    await sorting.selectOption('score:asc');
    expect((await sortResponse).ok()).toBe(true);
    await expect.poll(() => new URL(page.url()).searchParams.get('sort')).toBe('score');
    expect(new URL(page.url()).searchParams.get('order')).toBe('asc');
    await page.reload();
    await expect(search).toHaveValue('iNTEGRation');
    await expect(status).toHaveValue(selectedStatus);
    await expect(sorting).toHaveValue('score:asc');
    await expect(page.locator('.library-row:visible')).toHaveCount(1);
    await search.fill('zzzz_sem_resultado');
    await expect(page.getByText('Nenhuma obra encontrada', { exact: true })).toBeVisible();
    await expect(page.locator('.library-row:visible')).toHaveCount(0);
    await toolbar.getByRole('button', { name: 'Limpar filtros', exact: true }).click();
    await expect(search).toHaveValue('');
    await expect(status).toHaveValue('');
    await expect(page.locator('.library-row:visible')).toHaveCount(1);
    expect(new URL(page.url()).searchParams.has('q')).toBe(false);
    expect(new URL(page.url()).searchParams.has('status_id')).toBe(false);
    expect(new URL(page.url()).searchParams.get('editar')).toBe('1');
    await expect(sorting).toHaveValue('score:asc');
    expect(new URL(page.url()).searchParams.get('sort')).toBe('score');
    expect(new URL(page.url()).searchParams.get('order')).toBe('asc');
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(
      true,
    );
  });
}
