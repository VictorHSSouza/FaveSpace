import { afterEach, expect, it, vi } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';
import { VueQueryPlugin } from '@tanstack/vue-query';
import { AxiosError } from 'axios';
import FollowRequestsPanel from '../src/features/profiles/FollowRequestsPanel.vue';
import { http } from '../src/lib/http';
import { queryClient } from '../src/lib/query';
import { currentUser, clearSession } from '../src/features/auth/session';
afterEach(() => {
  clearSession();
  vi.restoreAllMocks();
});
it('revalida pedidos encerrados em outra sessão, sem repetir a decisão', async () => {
  currentUser.value = {
    id: 1,
    name: 'Pessoa',
    email: 'a@example.test',
    email_verified_at: '2026-11-16',
  };
  let closed = false;
  vi.spyOn(http, 'get').mockImplementation(async () => ({
    data: {
      data: closed
        ? []
        : [{ id: 4, requester_id: 2, target_id: 1, requester: { id: 2, name: 'Visitante' } }],
      current_page: 1,
      last_page: 1,
      total: closed ? 0 : 1,
      per_page: 25,
    },
  }));
  const mutation = vi.spyOn(http, 'request').mockImplementation(async () => {
    closed = true;
    throw new AxiosError('closed', '404', undefined, undefined, { status: 404 } as never);
  });
  const wrapper = mount(FollowRequestsPanel, {
    global: {
      plugins: [[VueQueryPlugin, { queryClient }]],
      stubs: { RouterLink: { template: '<a><slot /></a>' } },
    },
  });
  await flushPromises();
  expect(wrapper.text()).toContain('Visitante');
  await wrapper
    .findAll('button')
    .find((button) => button.text() === 'Aceitar')!
    .trigger('click');
  await flushPromises();
  await vi.waitFor(() => expect(wrapper.text()).toContain('Nenhuma solicitação pendente'));
  expect(wrapper.text()).not.toContain('Visitante');
  expect(mutation).toHaveBeenCalledTimes(1);
  expect(mutation.mock.calls[0]?.[0]).toMatchObject({
    method: 'patch',
    url: '/api/v1/follow-requests/4',
    data: { decision: 'accepted' },
  });
  wrapper.unmount();
});
