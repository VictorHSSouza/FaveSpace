import { afterEach, expect, it, vi } from 'vitest';
import { AxiosError, AxiosHeaders } from 'axios';
import { mount, flushPromises } from '@vue/test-utils';
import { VueQueryPlugin } from '@tanstack/vue-query';
import { queryClient } from '../src/lib/query';
import { currentUser, clearSession } from '../src/features/auth/session';
import { http } from '../src/lib/http';
import ModerationPage from '../src/features/moderation/ModerationPage.vue';
afterEach(() => {
  clearSession();
  vi.restoreAllMocks();
});
it.each([403, 404])(
  'remove conteúdo anterior do cache após leitura rejeitada com %s',
  async (status) => {
    await queryClient.fetchQuery({
      queryKey: ['private-review'],
      queryFn: async () => ({ review: 'Texto privado' }),
      staleTime: 0,
    });
    const error = new AxiosError('Unavailable', undefined, undefined, undefined, {
      status,
      statusText: '',
      data: {},
      headers: new AxiosHeaders(),
      config: { headers: new AxiosHeaders() },
    });
    await expect(
      queryClient.fetchQuery({
        queryKey: ['private-review'],
        queryFn: async () => {
          throw error;
        },
        staleTime: 0,
      }),
    ).rejects.toBe(error);
    expect(queryClient.getQueryData(['private-review'])).toBeUndefined();
  },
);
it('não consulta moderação sem capacidades explícitas e reage à revogação', async () => {
  currentUser.value = {
    id: 1,
    name: 'Pessoa',
    email: 'a@example.test',
    email_verified_at: '2026-11-13',
  };
  const request = vi
    .spyOn(http, 'get')
    .mockResolvedValue({
      data: {
        data: [{ id: 1, status: 'open', reason: 'Conteúdo de teste' }],
        current_page: 1,
        last_page: 1,
        total: 1,
        per_page: 25,
      },
    });
  const wrapper = mount(ModerationPage, {
    global: { plugins: [[VueQueryPlugin, { queryClient }]] },
  });
  await flushPromises();
  expect(request).not.toHaveBeenCalled();
  expect(wrapper.text()).not.toContain('Conteúdo de teste');
  currentUser.value = { ...currentUser.value, permissions: ['users.manage'] };
  await flushPromises();
  expect(request).toHaveBeenCalledTimes(1);
  expect(wrapper.text()).toContain('Conteúdo de teste');
  currentUser.value = { ...currentUser.value, permissions: [] };
  await flushPromises();
  expect(wrapper.text()).not.toContain('Conteúdo de teste');
  wrapper.unmount();
});
