import { afterEach, expect, it, vi } from 'vitest';
import { flushPromises, mount } from '@vue/test-utils';
import { VueQueryPlugin } from '@tanstack/vue-query';
import ListEditor from '../src/features/lists/ListEditor.vue';
import { currentUser, clearSession } from '../src/features/auth/session';
import { queryClient } from '../src/lib/query';
import { http } from '../src/lib/http';

afterEach(() => {
  clearSession();
  vi.restoreAllMocks();
});
async function editor(statuses: { id: number; status: string }[]) {
  currentUser.value = {
    id: 1,
    name: 'Pessoa',
    email: 'a@example.test',
    email_verified_at: '2026-11-16',
  };
  const reads = vi.spyOn(http, 'get').mockImplementation(async (url) => {
    if (url === '/api/v1/anime/lists/statuses') return { data: { data: statuses } };
    if (url === '/api/v1/profile/me') return { data: { data: { id: 1, visibility: 'public' } } };
    throw new Error(`Unexpected endpoint: ${url}`);
  });
  const writes = vi.spyOn(http, 'request').mockResolvedValue({ data: { data: { id: 10 } } });
  const wrapper = mount(ListEditor, {
    props: { franchiseId: 3 },
    global: { plugins: [[VueQueryPlugin, { queryClient }]] },
  });
  await flushPromises();
  return { wrapper, reads, writes };
}
it('usa IDs retornados pela rota oficial e exige review ao selecionar Completed', async () => {
  const { wrapper, reads, writes } = await editor([
    { id: 73, status: 'Watching' },
    { id: 91, status: 'Completed' },
  ]);
  expect(reads.mock.calls.some(([url]) => url === '/api/v1/anime/lists/statuses')).toBe(true);
  const status = wrapper.find('select');
  expect(status.attributes('disabled')).toBeUndefined();
  expect(status.text()).toContain('Concluído');
  await status.setValue('91');
  await wrapper.find('form').trigger('submit');
  await flushPromises();
  expect(wrapper.text()).toContain('Escreva uma review para concluir esta franquia.');
  expect(writes).not.toHaveBeenCalled();
  await wrapper.find('textarea').setValue('Minha review de conclusão');
  await wrapper.find('form').trigger('submit');
  await flushPromises();
  expect(writes).toHaveBeenCalledWith(
    expect.objectContaining({
      method: 'post',
      url: '/api/v1/anime/lists',
      data: expect.objectContaining({ status_id: 91, review: 'Minha review de conclusão' }),
    }),
  );
  expect(wrapper.emitted('saved')).toHaveLength(1);
  wrapper.unmount();
});
it('mantém nota e review disponíveis quando o backend retorna uma coleção vazia', async () => {
  const { wrapper } = await editor([]);
  expect(wrapper.find('select').attributes('disabled')).toBeDefined();
  expect(wrapper.text()).toContain('Nenhum status está configurado');
  expect(wrapper.find('textarea').attributes('disabled')).toBeUndefined();
  expect(wrapper.find('input[aria-label="Nota pessoal"]').attributes('disabled')).toBeUndefined();
  wrapper.unmount();
});
