import { test, expect } from '@playwright/test';
import { seedBrowser } from './setup';
import { browserOrigin } from './environment';
test('overlays do HTML funcionam com mouse, teclado e movimento reduzido', async ({ page }) => {
  const fixtures = seedBrowser();
  await page.setViewportSize({ width: 1440, height: 1000 });
  await page.goto('/entrar');
  await page.getByLabel('E-mail', { exact: true }).fill('owner@integration.example.test');
  await page.getByLabel('Senha', { exact: true }).fill('integration-password123');
  await page.getByRole('button', { name: 'Entrar', exact: true }).click();
  await expect(page).toHaveURL(/\/inicio$/);
  const response = await page.request.get(`/api/v1/anime/lists/${fixtures.list_id}`, {
    headers: { Accept: 'application/json', Origin: browserOrigin },
  });
  const entry = (await response.json()).data;
  const cookie = (await page.context().cookies()).find((item) => item.name === 'XSRF-TOKEN');
  const favorite = await page.request.post(
    `/api/v1/anime/franchises/${entry.franchise_id}/favorite`,
    {
      headers: {
        Accept: 'application/json',
        Origin: browserOrigin,
        'X-XSRF-TOKEN': decodeURIComponent(cookie!.value),
      },
    },
  );
  expect(favorite.ok()).toBe(true);
  await page.goto('/inicio');
  const card = page.locator('.work-card').first(),
    overlay = card.locator('[data-work-overlay]');
  await expect(card).toBeVisible();
  await expect.poll(() => overlay.evaluate((el) => getComputedStyle(el).opacity)).toBe('0');
  await card.hover();
  await expect.poll(() => overlay.evaluate((el) => getComputedStyle(el).opacity)).toBe('1');
  await page.mouse.move(0, 0);
  await expect.poll(() => overlay.evaluate((el) => getComputedStyle(el).opacity)).toBe('0');
  await page.keyboard.press('Tab');
  await card.focus();
  await expect.poll(() => overlay.evaluate((el) => getComputedStyle(el).opacity)).toBe('1');
  await page.emulateMedia({ reducedMotion: 'reduce' });
  const duration = await card
    .locator('.cover')
    .evaluate((el) => parseFloat(getComputedStyle(el).transitionDuration));
  expect(duration).toBeLessThan(0.1);
  for (const width of [320, 390, 768, 1024, 1440]) {
    await page.setViewportSize({ width, height: 1000 });
    expect(await page.evaluate(() => document.documentElement.scrollWidth <= innerWidth)).toBe(
      true,
    );
  }
  await expect(
    page.getByText('A seleção global de citações ainda não está disponível.', { exact: true }),
  ).toBeVisible();
});
