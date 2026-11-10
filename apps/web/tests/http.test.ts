import { afterEach, describe, expect, it } from 'vitest';
import { AxiosError, AxiosHeaders } from 'axios';
import { http, message, normalizePage, send } from '../src/lib/http';
import { safeUrl } from '../src/lib/format';
const originalAdapter = http.defaults.adapter;
afterEach(() => {
  http.defaults.adapter = originalAdapter;
});
describe('Contratos HTTP', () => {
  it('preserva totais nas duas formas de paginação do Laravel', () => {
    const raw = { data: [{ id: 10 }], current_page: 2, last_page: 3, per_page: 25, total: 51 };
    expect(normalizePage(raw)).toEqual({
      data: [{ id: 10 }],
      meta: { current_page: 2, last_page: 3, per_page: 25, total: 51 },
    });
    expect(
      normalizePage({ data: [], meta: { current_page: 1, last_page: 1, total: 0, per_page: 25 } })
        .meta.total,
    ).toBe(0);
  });
  it('renova CSRF uma vez antes de repetir uma escrita rejeitada por 419', async () => {
    const calls: string[] = [];
    http.defaults.adapter = async (config) => {
      calls.push(config.url!);
      if (calls.length === 1)
        throw new AxiosError('CSRF', undefined, config, undefined, {
          status: 419,
          statusText: '',
          data: {},
          headers: new AxiosHeaders(),
          config,
        });
      return {
        status: 200,
        statusText: '',
        data: { saved: true },
        headers: new AxiosHeaders(),
        config,
      };
    };
    await expect(send('post', '/example', { body: 'hello' })).resolves.toEqual({ saved: true });
    expect(calls).toEqual(['/api/v1/example', '/sanctum/csrf-cookie', '/api/v1/example']);
  });
  it('não entra em repetição infinita se o CSRF continuar inválido', async () => {
    let writes = 0;
    http.defaults.adapter = async (config) => {
      if (config.url === '/sanctum/csrf-cookie')
        return { status: 204, statusText: '', data: '', headers: new AxiosHeaders(), config };
      writes++;
      throw new AxiosError('CSRF', undefined, config, undefined, {
        status: 419,
        statusText: '',
        data: {},
        headers: new AxiosHeaders(),
        config,
      });
    };
    await expect(send('patch', '/example', {})).rejects.toBeInstanceOf(AxiosError);
    expect(writes).toBe(2);
  });
  it('explica o tempo de espera de um limite de requisições', () => {
    const error = new AxiosError('limit', undefined, undefined, undefined, {
      status: 429,
      statusText: '',
      data: {},
      headers: { 'retry-after': '42' },
      config: { headers: new AxiosHeaders() },
    });
    expect(message(error)).toContain('42 segundos');
  });
  it('aceita apenas imagens HTTP ou HTTPS', () => {
    expect(safeUrl('javascript:alert(1)')).toBeUndefined();
    expect(safeUrl('data:image/svg+xml,<svg/>')).toBeUndefined();
    expect(safeUrl('https://example.com/image.jpg')).toBe('https://example.com/image.jpg');
  });
});
