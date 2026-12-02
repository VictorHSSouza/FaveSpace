import { expect, test } from '@playwright/test';
import { seedBrowser } from './setup';
import { browserOrigin } from './environment';

test('favoritos independentes e sorteio mantém a última citação', async ({ page }) => {
  const fixtures = seedBrowser();
  await page.route('**/api/v1/me/favorites/catalog*', (route) =>
    route.fulfill({
      json: {
        data: [
          {
            id: 1,
            type: 'franchise',
            target: { id: 123, title: 'Favorito de teste', image: null },
          },
        ],
        meta: { total: 1, current_page: 1, last_page: 1, per_page: 25 },
      },
    }),
  );
  await page.route('**/api/v1/anime/lists?*', (route) =>
    new URL(route.request().url()).searchParams.has('score_min')
      ? route.fulfill({ status: 500, json: {} })
      : route.continue(),
  );
  let draws = 0;
  await page.route('**/api/v1/character/quotes/random?*', async (route) => {
    const query = new URL(route.request().url()).searchParams;
    expect(query.get('language')).toBe('pt-BR');
    expect(query.get('is_spoiler')).toBe('0');
    draws++;
    if (draws === 1) return route.fulfill({ status: 404, json: {} });
    if (draws === 4)
      return route.fulfill({ status: 429, headers: { 'Retry-After': '2' }, json: {} });
    return route.fulfill({
      json: {
        data: {
          id: draws === 5 ? 2 : 1,
          text: draws === 5 ? 'Segunda citação de teste' : 'Primeira citação de teste',
          character: { id: 1, name: 'Personagem de teste' },
          likes_count: 0,
          viewer_liked: false,
        },
      },
    });
  });

  await page.goto('/entrar');
  await page.getByLabel('E-mail', { exact: true }).fill('owner@integration.example.test');
  await page.getByLabel('Senha', { exact: true }).fill('integration-password123');
  await page.getByRole('button', { name: 'Entrar', exact: true }).click();
  const favorites = page.getByRole('region', { name: 'Animes favoritos' });
  await expect(favorites.getByRole('heading', { name: 'Favorito de teste' })).toBeVisible();
  await expect(favorites.getByRole('heading', { level: 3 })).toHaveCount(1);
  await expect(favorites.getByRole('link', { name: 'Favorito de teste' })).toHaveAttribute(
    'href',
    /\/explorar\?q=Favorito(?:\+|%20)de(?:\+|%20)teste&aba=animes/,
  );
  await expect(
    page.getByText('Nenhuma citação em português sem spoiler disponível.'),
  ).toBeVisible();

  await page.reload();
  await expect(page.getByText('Primeira citação de teste')).toBeVisible();
  const next = page.getByRole('button', { name: 'Outra citação' });
  await next.click();
  await expect(page.getByText('O sorteio retornou a mesma citação.')).toBeVisible();
  await next.click();
  await expect(page.getByText('Primeira citação de teste')).toBeVisible();
  await expect(next).toBeDisabled();
  await expect(next).toBeEnabled();
  await next.click();
  await expect(page.getByText('Segunda citação de teste')).toBeVisible();
  const response = await page.request.get(`/api/v1/anime/lists/${fixtures.list_id}`, {
    headers: { Accept: 'application/json', Origin: browserOrigin },
  });
  expect(response.ok()).toBe(true);
  const { data: entry } = await response.json();
  await page.route('**/api/v1/me/favorites/catalog*', (route) =>
    route.fulfill({
      json: {
        data: [{ id: 2, type: 'franchise', target: entry.franchise }],
        meta: { total: 1, current_page: 1, last_page: 1, per_page: 25 },
      },
    }),
  );
  await page.route('**/api/v1/anime/lists?*', (route) =>
    new URL(route.request().url()).searchParams.has('score_min')
      ? route.fallback()
      : route.fulfill({ json: { data: [{ ...entry, score: 8 }] } }),
  );
  await page.reload();
  await expect(favorites.getByRole('heading', { level: 3 })).toHaveCount(1);
  await expect(favorites.getByRole('heading', { level: 3 }).getByRole('link')).toHaveAttribute(
    'href',
    `/biblioteca/${fixtures.list_id}`,
  );
  await page.setViewportSize({ width: 1440, height: 900 });
  await page.emulateMedia({ reducedMotion: 'no-preference' });
  const cover = favorites.locator('article').first();
  const image = cover.locator('[class*="group-hover:scale-105"]');
  await cover.hover();
  await expect.poll(() => image.evaluate((el) => getComputedStyle(el).scale)).toBe('1.05');
  await expect(cover.getByRole('heading', { level: 3 })).toBeVisible();
  const featured = page.locator('[class*="animate-slow-zoom"]').first();
  await expect
    .poll(() => featured.evaluate((el) => getComputedStyle(el).animationName))
    .toBe('slow-zoom');
  await page.emulateMedia({ reducedMotion: 'reduce' });
  await expect
    .poll(() => featured.evaluate((el) => getComputedStyle(el).animationName))
    .toBe('none');
  for (const theme of ['light', 'dark'] as const) {
    await page.emulateMedia({ colorScheme: theme });
    for (const width of [320, 390, 768, 1024]) {
      await page.setViewportSize({ width, height: 900 });
      await expect
        .poll(() => page.evaluate(() => document.documentElement.scrollWidth))
        .toBeLessThanOrEqual(width);
    }
  }
});
