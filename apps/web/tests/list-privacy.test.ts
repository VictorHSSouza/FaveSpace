import { afterEach, expect, it, vi } from 'vitest';
import { mount, flushPromises } from '@vue/test-utils';
import { VueQueryPlugin, QueryClient } from '@tanstack/vue-query';
import { http } from '../src/lib/http';
import ListEditor from '../src/features/lists/ListEditor.vue';
import type { ListEntry } from '../src/types/api';

afterEach(() => vi.restoreAllMocks());
it.each([false, true])(
  'explica a visibilidade herdada da primeira review e oferece controle somente para reviews posteriores (%s)',
  async (hasHistory) => {
    vi.spyOn(http, 'get').mockResolvedValue({ data: { data: [{ id: 73, status: 'Watching' }] } });
    const entry = {
      id: 1,
      is_public: true,
      score_manual: false,
      reviews: hasHistory ? [{ id: 2 }] : [],
    } as ListEntry;
    const client = new QueryClient({ defaultOptions: { queries: { retry: false } } });
    const wrapper = mount(ListEditor, {
      props: { entry },
      global: { plugins: [[VueQueryPlugin, { queryClient: client }]] },
    });
    await flushPromises();
    expect(wrapper.text().includes('Publicar esta nova review')).toBe(hasHistory);
    expect(wrapper.text().includes('A primeira review acompanha a visibilidade da lista.')).toBe(
      !hasHistory,
    );
    wrapper.unmount();
    client.clear();
  },
);
