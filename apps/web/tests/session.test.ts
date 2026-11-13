import { afterEach, expect, it, vi } from 'vitest';
import { http } from '../src/lib/http';
import {
  clearSession,
  currentUser,
  restoreSession,
  authenticate,
} from '../src/features/auth/session';
import { queryClient } from '../src/lib/query';
import { internalRedirect } from '../src/app/router';
afterEach(() => {
  clearSession();
  vi.restoreAllMocks();
});
it('restaura uma sessão uma única vez quando há chamadas concorrentes', async () => {
  const get = vi
    .spyOn(http, 'get')
    .mockResolvedValue({ data: { id: 9, name: 'Pessoa', email: 'p@example.test' } });
  await Promise.all([restoreSession(), restoreSession()]);
  expect(get).toHaveBeenCalledTimes(1);
  expect(currentUser.value?.id).toBe(9);
});
it('não restaura uma conta nem seu cache após o encerramento da sessão', async () => {
  let finish!: (value: unknown) => void;
  vi.spyOn(http, 'get').mockImplementation(
    () =>
      new Promise((resolve) => {
        finish = resolve;
      }),
  );
  const pending = restoreSession();
  queryClient.setQueryData(['list', 1], { review: 'Texto privado' });
  clearSession();
  finish({ data: { id: 1 } });
  await pending;
  expect(currentUser.value).toBeNull();
  expect(queryClient.getQueryData(['list', 1])).toBeUndefined();
});
it('inicializa CSRF antes de autenticar e não persiste Bearer', async () => {
  const calls: string[] = [];
  vi.spyOn(http, 'get').mockImplementation(async (path) => {
    calls.push(path);
    return { data: {} };
  });
  vi.spyOn(http, 'request').mockImplementation(async (config) => {
    calls.push(String(config.url));
    return { data: { user: { id: 7, email: 'p@example.test' }, token: 'never-persist' } };
  });
  await authenticate('/login', { email: 'p@example.test', password: 'Password123!' });
  expect(calls).toEqual(['/sanctum/csrf-cookie', '/api/v1/login']);
  expect(currentUser.value?.id).toBe(7);
  expect(localStorage.length).toBe(0);
});
it.each([
  'https://example.org',
  '//example.org',
  '/%2fexample.org',
  '/\\example.org',
  '/%5cexample.org',
  '/entrar',
  '/cadastro?x=1',
  '/listas/1\n',
])('recusa retorno inseguro %s', (value) => expect(internalRedirect(value)).toBe('/inicio'));
it('preserva um destino interno válido', () =>
  expect(internalRedirect('/listas/42?editar=1')).toBe('/listas/42?editar=1'));
