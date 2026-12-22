import { createECDH } from 'node:crypto';
import { expect, test } from '@playwright/test';
import { seedBrowser } from './setup';

// O Chromium reduzido dos outros testes sempre nega notificações; o completo, sem janela, aceita.
test.use({ channel: 'chromium' });

test('notificações no aparelho: ativar, escolher, tocar no aviso e parar ao sair', async ({
  page,
  context,
}) => {
  seedBrowser();
  await context.grantPermissions(['notifications']);
  // O cadastro no serviço do navegador sai para a internet: aqui ele é simulado, com uma chave de
  // verdade para a API aceitar. Todo o resto (service worker, aviso e toque) é o do navegador.
  const device = createECDH('prime256v1');
  const keys = { p256dh: device.generateKeys('base64url'), auth: 'AAAAAAAAAAAAAAAAAAAAAA' };
  await page.addInitScript((keys) => {
    const endpoint = 'https://fcm.googleapis.com/fcm/send/teste-navegador';
    const subscription = {
      endpoint,
      options: {},
      toJSON: () => ({ endpoint, keys }),
      unsubscribe: async () => {
        localStorage.removeItem('teste.cadastro');
        return true;
      },
    } as unknown as PushSubscription;
    PushManager.prototype.getSubscription = async () =>
      localStorage.getItem('teste.cadastro') ? subscription : null;
    PushManager.prototype.subscribe = async () => {
      localStorage.setItem('teste.cadastro', '1');
      return subscription;
    };
  }, keys);

  const signIn = async () => {
    await page.goto('/entrar');
    await page
      .getByLabel('E-mail ou nome de usuário', { exact: true })
      .fill('owner@integration.example.test');
    await page.getByLabel('Senha', { exact: true }).fill('integration-password123');
    await page.getByRole('button', { name: 'Entrar', exact: true }).click();
    await expect(page).toHaveURL((url) => url.pathname === '/', { timeout: 20000 });
  };
  await signIn();
  await page.goto('/notificacoes');
  await page.getByRole('link', { name: 'Avisar no aparelho' }).click();
  await expect(page).toHaveURL(/configuracoes\/notificacoes$/);

  // Escolhas salvas na hora.
  await expect(page.getByLabel(/^Mensagens/)).toBeChecked();
  await expect(page.getByLabel(/Esconder nomes/)).not.toBeChecked();
  const saved = page.waitForResponse((response) => response.url().endsWith('/push/preferences'));
  await page.getByLabel(/Esconder nomes/).check();
  expect((await saved).ok()).toBe(true);

  await page.getByRole('button', { name: 'Ativar neste aparelho' }).click();
  await expect(page.getByRole('button', { name: 'Enviar um teste' })).toBeVisible();
  await page.reload();
  await expect(page.getByText('· este aparelho')).toBeVisible();
  await expect(page.getByLabel(/Esconder nomes/)).toBeChecked();

  // O aviso chega ao service worker pelo protocolo do navegador, como viria da internet.
  const cdp = await context.newCDPSession(page);
  const registered = new Promise<string>((resolve) =>
    cdp.on('ServiceWorker.workerRegistrationUpdated', ({ registrations }) => {
      const found = registrations.find((item) => !item.isDeleted);
      if (found) resolve(found.registrationId);
    }),
  );
  await cdp.send('ServiceWorker.enable');
  const origin = new URL(page.url()).origin;
  await cdp.send('ServiceWorker.deliverPushMessage', {
    origin,
    registrationId: await registered,
    data: JSON.stringify({
      web_push: 8030,
      notification: {
        title: 'Você tem uma mensagem nova',
        tag: 'conversa-1',
        navigate: `${origin}/feed`,
      },
    }),
  });
  const shown = () =>
    page.evaluate(async () => {
      const registration = await navigator.serviceWorker.ready;
      return (await registration.getNotifications()).map((item) => item.title);
    });
  await expect.poll(shown).toEqual(['Você tem uma mensagem nova']);

  // Tocar leva à tela na mesma janela, sem recarregar a página.
  await page.evaluate(() => Object.assign(window, { mesmaPagina: true }));
  const [worker] = context.serviceWorkers();
  await worker.evaluate(async () => {
    const scope = self as unknown as {
      registration: ServiceWorkerRegistration;
      NotificationEvent: new (type: string, init: { notification: Notification }) => Event;
      dispatchEvent(event: Event): boolean;
    };
    const [notification] = await scope.registration.getNotifications();
    scope.dispatchEvent(new scope.NotificationEvent('notificationclick', { notification }));
  });
  await expect(page).toHaveURL(/\/feed$/);
  expect(await page.evaluate(() => 'mesmaPagina' in window)).toBe(true);

  // Sair esquece o aparelho no navegador e na API.
  await page.getByRole('button', { name: 'Sair' }).click();
  await page.getByRole('dialog').getByRole('button', { name: 'Sair' }).click();
  await expect(page).toHaveURL(/\/entrar/);
  expect(await page.evaluate(() => localStorage.getItem('teste.cadastro'))).toBeNull();
  await signIn();
  await page.goto('/configuracoes/notificacoes');
  await expect(page.getByRole('button', { name: 'Ativar neste aparelho' })).toBeVisible();
  await expect(page.getByRole('heading', { name: 'Seus aparelhos' })).toHaveCount(0);
});
