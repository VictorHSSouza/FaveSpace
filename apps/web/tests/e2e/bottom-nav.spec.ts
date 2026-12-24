import { expect, test, type Locator } from '@playwright/test';
import { seedBrowser } from './setup';

const top = async (item: Locator) => (await item.boundingBox())!.y;
const bottom = async (item: Locator) => {
  const box = (await item.boundingBox())!;
  return box.y + box.height;
};

test('celular: atalhos no pé da tela, sem cobrir nada', async ({ page }) => {
  const fixtures = seedBrowser();
  await page.route('**/conversations/unread-count', (route) =>
    route.fulfill({ json: { data: { conversations: 2, requests: 1 } } }),
  );
  const bar = page.getByRole('navigation', { name: 'Atalhos' });

  // Sem conta, não há atalhos; no computador, o menu lateral basta.
  await page.setViewportSize({ width: 390, height: 780 });
  await page.goto('/entrar');
  await expect(page.getByLabel('Senha', { exact: true })).toBeVisible();
  await expect(bar).toHaveCount(0);
  await page
    .getByLabel('E-mail ou nome de usuário', { exact: true })
    .fill('member@integration.example.test');
  await page.getByLabel('Senha', { exact: true }).fill('integration-password123');
  await page.getByRole('button', { name: 'Entrar', exact: true }).click();
  await expect(page).toHaveURL((url) => url.pathname === '/', { timeout: 20000 });
  await expect(bar).toBeVisible();
  await page.setViewportSize({ width: 1280, height: 780 });
  await expect(bar).toBeHidden();
  // O botão flutuante de mensagens é do computador: no tablet repetiria o atalho.
  const dock = page.getByRole('button', { name: 'Mensagens' });
  await expect(dock).toBeVisible();
  await page.setViewportSize({ width: 820, height: 780 });
  await expect(bar).toBeVisible();
  await expect(dock).toBeHidden();

  // Os cinco destinos a um toque; o número some quando a própria tela de mensagens está aberta.
  await page.setViewportSize({ width: 390, height: 780 });
  await expect(bar.getByRole('link', { name: 'Mensagens' })).toContainText('3 não lidas');
  for (const [name, path] of [
    ['Explorar', '/explorar'],
    ['Biblioteca', '/biblioteca'],
    ['Feed', '/feed'],
    ['Mensagens', '/mensagens'],
    ['Home', '/'],
  ]) {
    await bar.getByRole('link', { name }).click();
    await expect(page).toHaveURL((url) => url.pathname === path);
    await expect(bar.locator('[aria-current=page]')).toHaveCount(1);
    await expect(bar.getByRole('link', { name })).toHaveAttribute('aria-current', 'page');
    if (name === 'Mensagens') await expect(bar.getByText('não lidas')).toHaveCount(0);
  }

  // Rodapé inteiro acima da barra e nada sobrando para os lados, também em 320 px.
  for (const width of [390, 320]) {
    await page.setViewportSize({ width, height: 640 });
    for (const path of ['/', '/biblioteca', '/feed', '/configuracoes']) {
      await page.goto(path);
      const footer = page.getByRole('contentinfo').getByRole('link', { name: 'Privacidade' });
      await expect(footer).toBeVisible();
      await expect(async () => {
        await page.evaluate(() => window.scrollTo(0, document.body.scrollHeight));
        expect(await bottom(footer)).toBeLessThanOrEqual(await top(bar));
      }).toPass();
      expect(
        await page.evaluate(() => document.documentElement.scrollWidth - window.innerWidth),
      ).toBeLessThanOrEqual(0);
    }
    for (const link of await bar.getByRole('link').all())
      expect(
        await link.evaluate((node) => {
          const label = node.lastElementChild!;
          return label.scrollWidth - label.clientWidth;
        }),
      ).toBeLessThanOrEqual(0);
  }

  // Os avisos aparecem acima da barra.
  await page.setViewportSize({ width: 390, height: 780 });
  await page.goto(`/anime/${fixtures.franchise_id}`);
  await page.getByRole('button', { name: 'Favoritar anime' }).click();
  const toast = page.getByRole('status').filter({ has: page.getByRole('button', { name: 'Ver' }) });
  await expect(toast).toBeVisible();
  await expect(async () => {
    expect(await bottom(toast)).toBeLessThanOrEqual(await top(bar));
  }).toPass();

  // Com o teclado aberto (campo em foco e tela encolhida) a barra sai da frente e depois volta.
  await page.goto('/explorar');
  await page
    .getByRole('main')
    .getByRole('searchbox')
    .or(page.getByRole('main').getByRole('textbox'))
    .first()
    .click();
  await expect(bar).toBeVisible();
  await page.setViewportSize({ width: 390, height: 440 });
  await expect(bar).toHaveCount(0);
  await page.setViewportSize({ width: 390, height: 780 });
  await expect(bar).toBeVisible();

  // A conversa aberta usa a tela toda.
  await page.goto('/mensagens/1');
  await expect(page.getByRole('main')).toBeVisible();
  await expect(bar).toHaveCount(0);
});
