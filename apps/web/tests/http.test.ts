import { afterEach, expect, it } from 'vitest';
import { AxiosError, AxiosHeaders } from 'axios';
import { http, normalizePage, retryDelay, send } from '../src/lib/http';
const adapter = http.defaults.adapter;
afterEach(() => {
  http.defaults.adapter = adapter;
});
it('normaliza os dois paginadores sem alterar totais', () => {
  expect(
    normalizePage({ data: [], current_page: 2, last_page: 3, total: 51, per_page: 25 }).meta,
  ).toEqual({ current_page: 2, last_page: 3, total: 51, per_page: 25 });
  expect(
    normalizePage({ data: [], meta: { current_page: 1, last_page: 1, total: 0, per_page: 25 } })
      .meta.total,
  ).toBe(0);
});
it('renova uma única vez o CSRF e preserva o PATCH original', async () => {
  const calls: string[] = [];
  let attempts = 0;
  http.defaults.adapter = async (config) => {
    calls.push(config.url!);
    if (config.url !== '/sanctum/csrf-cookie' && ++attempts <= 2)
      throw new AxiosError('CSRF', undefined, config, undefined, {
        status: 419,
        statusText: '',
        data: {},
        headers: new AxiosHeaders(),
        config,
      });
    return { status: 204, statusText: '', data: {}, headers: new AxiosHeaders(), config };
  };
  await expect(send('patch', '/anime/lists/3', { score: 8 })).rejects.toMatchObject({
    response: { status: 419 },
  });
  expect(calls).toEqual(['/api/v1/anime/lists/3', '/sanctum/csrf-cookie', '/api/v1/anime/lists/3']);
});
it('respeita Retry-After em segundos', () => {
  const error = new AxiosError('', undefined, undefined, undefined, {
    status: 429,
    data: {},
    headers: new AxiosHeaders({ 'retry-after': '12' }),
    statusText: '',
    config: { headers: new AxiosHeaders() },
  });
  expect(retryDelay(error)).toBe(12);
});
