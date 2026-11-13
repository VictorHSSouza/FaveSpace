import { afterEach, expect, it, vi } from 'vitest';
import { mount, flushPromises } from '@vue/test-utils';
import { VueQueryPlugin } from '@tanstack/vue-query';
import ProfilePage from '../src/features/profiles/ProfilePage.vue';
import { http } from '../src/lib/http';
import { queryClient } from '../src/lib/query';
import { currentUser, clearSession } from '../src/features/auth/session';
vi.mock('vue-router', () => ({
  useRoute: () => ({ params: { id: '2' } }),
  useRouter: () => ({ replace: vi.fn() }),
}));
afterEach(() => {
  clearSession();
  vi.restoreAllMocks();
});
it('renderiza apenas o cartão básico fora da audiência, sem consultar conteúdo', async () => {
  currentUser.value = {
    id: 1,
    name: 'Visitante',
    email: 'a@example.test',
    email_verified_at: null,
  };
  const request = vi
    .spyOn(http, 'get')
    .mockResolvedValue({
      data: {
        data: {
          id: 2,
          name: 'Pessoa',
          can_view_content: false,
          viewer_follows: false,
          follows_viewer: false,
          viewer_is_close_friend: false,
          bio: 'Bio que não pode aparecer',
          followers_count: 123,
        },
      },
    });
  const wrapper = mount(ProfilePage, {
    global: {
      plugins: [[VueQueryPlugin, { queryClient }]],
      stubs: { RouterLink: { template: '<a><slot /></a>' } },
    },
  });
  await flushPromises();
  expect(wrapper.text()).toContain('Pessoa');
  expect(wrapper.text()).not.toContain('Bio que não pode aparecer');
  expect(wrapper.text()).not.toContain('123 seguidores');
  expect(request).toHaveBeenCalledTimes(1);
  expect(request.mock.calls[0][0]).toBe('/api/v1/profile/2');
  wrapper.unmount();
});
