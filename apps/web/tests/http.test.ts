import { afterEach, describe, expect, it, vi } from 'vitest';
import { collectionApi } from '@/api';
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

describe('coleções de uma pessoa', () => {
  afterEach(() => vi.unstubAllGlobals());

  it('mantém o resumo dos favoritos ao lado da página', async () => {
    const favorites = { animes_count: 2, characters_count: 1, reviews_count: 0, covers: [] };
    vi.stubGlobal('fetch', () =>
      Promise.resolve(
        new Response(JSON.stringify({ data: [], current_page: 1, last_page: 1, favorites }), {
          headers: { 'Content-Type': 'application/json' },
        }),
      ),
    );
    expect(await collectionApi.ofUser(7)).toMatchObject({
      data: [],
      meta: { last_page: 1 },
      favorites,
    });
  });
});
