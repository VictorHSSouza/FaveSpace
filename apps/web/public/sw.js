// Service worker mínimo: sem rede, mostra a página "Sem conexão" no lugar do erro do navegador, e
// mostra as notificações no aparelho. Só aquela página fica guardada; páginas e respostas da API
// nunca entram no cache.
const CACHE = 'favespace-offline-v2';
const OFFLINE = '/offline.html';

self.addEventListener('install', (event) => {
  event.waitUntil(
    caches
      .open(CACHE)
      .then((cache) => cache.add(new Request(OFFLINE, { cache: 'reload' })))
      .then(() => self.skipWaiting()),
  );
});

self.addEventListener('activate', (event) => {
  event.waitUntil(
    caches
      .keys()
      .then((names) =>
        Promise.all(
          names
            .filter((name) => name.startsWith('favespace-offline-') && name !== CACHE)
            .map((name) => caches.delete(name)),
        ),
      )
      .then(() => self.clients.claim()),
  );
});

self.addEventListener('fetch', (event) => {
  if (event.request.mode !== 'navigate') return;
  event.respondWith(
    fetch(event.request).catch(async () => (await caches.match(OFFLINE)) ?? Response.error()),
  );
});

// Notificações no aparelho. A API manda o formato declarativo da Apple: { notification: { title,
// navigate, tag, app_badge } }. O texto da mensagem nunca vem; abrir leva à tela, que pede à API.
const APP = self.location.origin;

/** Só endereços do próprio site; qualquer outro abre a tela inicial. */
function ownPath(address) {
  try {
    const url = new URL(address, APP);
    return url.origin === APP ? url.pathname + url.search + url.hash : '/';
  } catch {
    return '/';
  }
}

self.addEventListener('push', (event) => {
  let content = {};
  try {
    content = event.data?.json().notification ?? {};
  } catch {
    // Conteúdo ilegível: o navegador exige mostrar algo, então vale o aviso genérico.
  }
  const unread = Number(content.app_badge);
  event.waitUntil(
    Promise.all([
      self.registration.showNotification(content.title || 'Você tem uma novidade no FaveSpace', {
        lang: 'pt-BR',
        // Mesma marca: substitui a anterior, e toca de novo.
        tag: content.tag || 'favespace',
        renotify: true,
        icon: '/icons/icon-192.png',
        badge: '/icons/badge-96.png',
        data: { path: ownPath(content.navigate) },
      }),
      content.app_badge !== undefined && 'setAppBadge' in self.navigator
        ? self.navigator.setAppBadge(unread || 0).catch(() => undefined)
        : undefined,
    ]),
  );
});

/** Pede à tela aberta que vá até o endereço, sem recarregar; `false` se ela não responder. */
function askToOpen(client, path) {
  return new Promise((resolve) => {
    const channel = new MessageChannel();
    const timer = setTimeout(() => resolve(false), 1500);
    channel.port1.onmessage = () => {
      clearTimeout(timer);
      resolve(true);
    };
    client.postMessage({ type: 'favespace:open', path }, [channel.port2]);
  });
}

self.addEventListener('notificationclick', (event) => {
  event.notification.close();
  const path = event.notification.data?.path ?? '/';
  event.waitUntil(
    (async () => {
      const windows = await self.clients.matchAll({ type: 'window', includeUncontrolled: true });
      const open = windows.find((client) => client.focused) ?? windows[0];
      if (!open) return self.clients.openWindow(path);
      // O foco vem antes: o navegador só o permite logo depois do toque.
      await open.focus().catch(() => undefined);
      if (await askToOpen(open, path)) return;
      // Página "Sem conexão" ou versão antiga do site: carrega o endereço de uma vez.
      await open.navigate(path).catch(() => self.clients.openWindow(path));
    })(),
  );
});
