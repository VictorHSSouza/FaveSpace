import { afterEach, expect, it, vi } from 'vitest';
import { http } from '../src/lib/http';
import { clearSession, currentUser, restoreSession } from '../src/features/auth/session';
import { queryClient } from '../src/lib/query';
import { internalRedirect } from '../src/app/router';
afterEach(() => {
  clearSession();
  vi.restoreAllMocks();
});
it('deduplica a restauração da sessão', async () => {
  const get = vi.spyOn(http, 'get').mockResolvedValue({ data: { id: 1, name: 'Viewer' } });
  await Promise.all([restoreSession(), restoreSession()]);
  expect(get).toHaveBeenCalledTimes(1);
  expect(currentUser.value?.id).toBe(1);
});
it('descarta uma resposta de sessão recebida depois do logout', async () => {
  let resolve!: (value: unknown) => void;
  vi.spyOn(http, 'get').mockImplementation(
    () =>
      new Promise((done) => {
        resolve = done;
      }),
  );
  const pending = restoreSession();
  queryClient.setQueryData(['private'], { secret: 'belongs to previous account' });
  clearSession();
  resolve({ data: { id: 1, name: 'Old account' } });
  await pending;
  expect(currentUser.value).toBeNull();
  expect(queryClient.getQueryData(['private'])).toBeUndefined();
});
it('mantém o retorno do login dentro da aplicação', () => {
  expect(internalRedirect('https://evil.example')).toBe('/inicio');
  expect(internalRedirect('//evil.example')).toBe('/inicio');
  expect(internalRedirect('/\\evil.example')).toBe('/inicio');
  expect(internalRedirect('/entrar')).toBe('/inicio');
  expect(internalRedirect('/listas/42')).toBe('/listas/42');
});
