import { expect, test } from '@playwright/test';
import { seedBrowser } from './setup';

test('sair: resposta atrasada de um pedido anterior não devolve a conta', async ({ browser }) => {
  seedBrowser();
  const context = await browser.newContext();
  const page = await context.newPage();
  await page.goto('/entrar');
  await page.getByLabel('Continuar conectado').check();
  await page
    .getByLabel('E-mail ou nome de usuário', { exact: true })
    .fill('owner@integration.example.test');
  await page.getByLabel('Senha', { exact: true }).fill('integration-password123');
  await page.getByRole('button', { name: 'Entrar', exact: true }).click();
  await expect(page).toHaveURL((url) => url.pathname === '/', { timeout: 20000 });
  await page.waitForLoadState('networkidle');

  // Estes pedidos saem do navegador com os cookies de antes do "Sair", mas o servidor só atende
  // depois: a sessão já acabou, e o cookie de "Continuar conectado" abre outra.
  let release = () => {};
  const signedOut = new Promise<void>((resolve) => (release = resolve));
  const late: Promise<number>[] = [];
  let holding = true;
  await page.route(
    (url) => url.pathname.startsWith('/api/v1/') && url.pathname !== '/api/v1/user',
    async (route) => {
      if (!holding || route.request().method() !== 'GET') return route.continue();
      const cookies = await context.cookies();
      const headers = {
        ...route.request().headers(),
        cookie: cookies.map(({ name, value }) => `${name}=${value}`).join('; '),
      };
      late.push(
        signedOut.then(async () => {
          // Fora do navegador, para só a resposta entregue à página mexer nos cookies dela.
          const response = await fetch(route.request().url(), { headers });
          await route
            .fulfill({
              status: response.status,
              headers: {
                'content-type': 'application/json',
                'set-cookie': response.headers.getSetCookie().join('\n'),
              },
              body: await response.text(),
            })
            .catch(() => {}); // Pedido já cancelado pela página.
          return response.status;
        }),
      );
    },
  );
  await page.goto('/biblioteca');
  await expect(page.getByRole('link', { name: /Seu Perfil/ })).toBeVisible();
  await expect.poll(() => late.length).toBeGreaterThan(2);
  // Um clique sem querer não sai: "Cancelar" mantém a conta aberta.
  await page.getByRole('button', { name: 'Sair' }).click();
  await page.getByRole('dialog').getByRole('button', { name: 'Cancelar' }).click();
  await expect(page.getByRole('dialog')).toBeHidden();
  await expect(page).toHaveURL(/\/biblioteca/);
  await page.getByRole('button', { name: 'Sair' }).click();
  await page.getByRole('dialog').getByRole('button', { name: 'Sair' }).click();
  await expect(page).toHaveURL(/\/entrar/);
  holding = false;
  release();
  expect(await Promise.all(late)).toContain(200);
  await page.waitForTimeout(500);

  await page.goto('/biblioteca');
  await expect(page).toHaveURL(/\/entrar\?redirect=/);
});
