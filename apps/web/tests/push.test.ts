import { readFileSync } from 'node:fs';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { deviceName, fingerprint, keyBytes, pushSupport } from '@/lib/push';

describe('pushSupport', () => {
  const device = { secure: true, supported: true, ios: false, installed: false } as const;

  it('deixa ativar, a não ser que a pessoa tenha bloqueado', () => {
    expect(pushSupport({ ...device, permission: 'default' })).toBe('ready');
    expect(pushSupport({ ...device, permission: 'granted' })).toBe('ready');
    expect(pushSupport({ ...device, permission: 'denied' })).toBe('denied');
  });

  it('no iPhone sem o aplicativo, manda instalar; instalado, deixa ativar', () => {
    expect(pushSupport({ ...device, supported: false, ios: true })).toBe('install');
    expect(pushSupport({ ...device, ios: true, installed: true, permission: 'default' })).toBe(
      'ready',
    );
  });

  it('explica o endereço sem HTTPS e o navegador sem suporte', () => {
    expect(pushSupport({ ...device, secure: false, supported: false })).toBe('insecure');
    expect(pushSupport({ ...device, supported: false })).toBe('unsupported');
    expect(pushSupport({ ...device, supported: false, ios: true, installed: true })).toBe(
      'unsupported',
    );
  });
});

describe('deviceName', () => {
  it.each([
    ['Mozilla/5.0 (Windows NT 10.0) Chrome/140.0 Safari/537.36 Edg/140.0', 0, 'Edge no Windows'],
    ['Mozilla/5.0 (Linux; Android 16) Chrome/140.0 Mobile Safari/537.36', 5, 'Chrome no Android'],
    ['Mozilla/5.0 (iPhone; CPU iPhone OS 18_4 like Mac OS X) Safari/604.1', 5, 'Safari no iPhone'],
    ['Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) Safari/605.1.15', 5, 'Safari no iPad'],
    ['Mozilla/5.0 (Macintosh; Intel Mac OS X 10_15_7) Safari/605.1.15', 0, 'Safari no Mac'],
    ['Mozilla/5.0 (X11; Linux x86_64; rv:140.0) Firefox/140.0', 0, 'Firefox no Linux'],
    ['Outro', 0, 'Navegador'],
  ])('%s', (agent, touch, name) => expect(deviceName(agent, touch)).toBe(name));
});

it('lê a chave do servidor, que vem sem os sinais + e /', () => {
  expect([...keyBytes('-_8A')]).toEqual([251, 255, 0]);
});

it('identifica o aparelho com o mesmo SHA-256 da API', async () => {
  expect(await fingerprint('abc')).toBe(
    'ba7816bf8f01cfea414140de5dae2223b00361a396177a9cb410ff61f20015ad',
  );
});

/** Executa o public/sw.js com um navegador de mentira. */
function worker(windows: object[] = []) {
  const handlers: Record<string, (event: unknown) => void> = {};
  const self = {
    location: { origin: 'https://fave.test' },
    navigator: { setAppBadge: vi.fn(async () => undefined) },
    registration: { showNotification: vi.fn(async () => undefined) },
    clients: { matchAll: async () => windows, openWindow: vi.fn(async () => undefined) },
    addEventListener: (name: string, handler: (event: unknown) => void) =>
      (handlers[name] = handler),
  };
  new Function('self', readFileSync('public/sw.js', 'utf8'))(self);
  const fire = async (name: string, event: object) => {
    let done: unknown;
    handlers[name]({ ...event, waitUntil: (work: unknown) => (done = work) });
    await done;
  };
  return {
    self,
    push: (json: () => unknown) => fire('push', { data: { json } }),
    click: (path: string) =>
      fire('notificationclick', { notification: { close: vi.fn(), data: { path } } }),
  };
}

describe('service worker: notificações', () => {
  beforeEach(() => void vi.useRealTimers());

  it('mostra o aviso, guarda o endereço e atualiza o número do ícone', async () => {
    const { self, push } = worker();
    await push(() => ({
      notification: {
        title: 'Ana escreveu para você',
        tag: 'conversa-7',
        navigate: 'https://fave.test/mensagens/7',
        app_badge: '3',
      },
    }));
    expect(self.registration.showNotification).toHaveBeenCalledWith(
      'Ana escreveu para você',
      expect.objectContaining({ tag: 'conversa-7', data: { path: '/mensagens/7' } }),
    );
    expect(self.navigator.setAppBadge).toHaveBeenCalledWith(3);
  });

  it('nunca guarda endereço de outro site', async () => {
    for (const navigate of ['https://outro.test/x', 'javascript:alert(1)', '//outro.test/x']) {
      const { self, push } = worker();
      await push(() => ({ notification: { title: 'Oi', navigate } }));
      expect(self.registration.showNotification).toHaveBeenCalledWith(
        'Oi',
        expect.objectContaining({ data: { path: '/' } }),
      );
    }
  });

  it('com conteúdo ilegível, ainda mostra um aviso genérico', async () => {
    const { self, push } = worker();
    await push(() => {
      throw new SyntaxError();
    });
    expect(self.registration.showNotification).toHaveBeenCalledOnce();
    expect(self.navigator.setAppBadge).not.toHaveBeenCalled();
  });

  it('ao tocar, usa a janela aberta; sem janela, abre uma', async () => {
    const open = {
      focused: false,
      focus: vi.fn(async () => undefined),
      navigate: vi.fn(),
      postMessage: vi.fn((_: unknown, [port]: MessagePort[]) => port.postMessage('ok')),
    };
    const used = worker([open]);
    await used.click('/mensagens/7');
    expect(open.focus).toHaveBeenCalled();
    expect(open.postMessage.mock.calls[0][0]).toEqual({
      type: 'favespace:open',
      path: '/mensagens/7',
    });
    expect(open.navigate).not.toHaveBeenCalled();
    expect(used.self.clients.openWindow).not.toHaveBeenCalled();

    const closed = worker();
    await closed.click('/mensagens/7');
    expect(closed.self.clients.openWindow).toHaveBeenCalledWith('/mensagens/7');
  });

  it('se a página aberta não responde, carrega o endereço nela', async () => {
    vi.useFakeTimers();
    const silent = {
      focused: true,
      focus: async () => undefined,
      navigate: vi.fn(async () => undefined),
      postMessage: () => undefined,
    };
    const click = worker([silent]).click('/feed');
    await vi.advanceTimersByTimeAsync(2000);
    await click;
    expect(silent.navigate).toHaveBeenCalledWith('/feed');
  });
});
