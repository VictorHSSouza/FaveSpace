import { afterEach, describe, expect, it, vi } from 'vitest';
import { cancelReads, http, isCancelled } from '@/lib/http';

/** Servidor que nunca responde: só termina se o pedido for cancelado. */
const pending = vi.fn(
  (_url: string, { signal }: RequestInit) =>
    new Promise((_resolve, reject) => {
      const stop = () => reject(new DOMException('Aborted', 'AbortError'));
      if (signal?.aborted) stop();
      signal?.addEventListener('abort', stop);
    }),
);

describe('cancelar leituras ao sair', () => {
  afterEach(() => vi.unstubAllGlobals());

  it('cancela todas as leituras em andamento, com ou sem sinal próprio', async () => {
    vi.stubGlobal('fetch', pending);
    const own = new AbortController();
    const all = Promise.allSettled([http.get('/a'), http.get('/b', undefined, own.signal)]);
    cancelReads();
    for (const result of await all)
      expect(result.status === 'rejected' && isCancelled(result.reason)).toBe(true);
    expect(own.signal.aborted).toBe(false);
  });

  it('o sinal de quem chamou continua valendo', async () => {
    vi.stubGlobal('fetch', pending);
    const own = new AbortController();
    const result = http.get('/a', undefined, own.signal).catch(isCancelled);
    own.abort();
    expect(await result).toBe(true);
    expect(await http.get('/a', undefined, own.signal).catch(isCancelled)).toBe(true);
  });

  it('não cancela gravações nem leituras que começam depois', async () => {
    const signals: (AbortSignal | null | undefined)[] = [];
    vi.stubGlobal('fetch', (_url: string, init: RequestInit) => {
      signals.push(init.signal);
      return Promise.resolve(new Response('{}'));
    });
    const saved = http.post('/a');
    cancelReads();
    await saved;
    await http.get('/b');
    expect(signals.some((signal) => signal?.aborted)).toBe(false);
  });
});
