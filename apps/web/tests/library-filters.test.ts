import { afterEach, describe, expect, it, vi } from 'vitest';
import { defineComponent, h, nextTick, ref } from 'vue';
import { mount, flushPromises } from '@vue/test-utils';
import { createMemoryHistory, createRouter } from 'vue-router';
import { VueQueryPlugin } from '@tanstack/vue-query';
import { AxiosError, AxiosHeaders, type AxiosResponse } from 'axios';
import { librarySortOptions, libraryStatusOptions } from '../src/features/lists/filters';
import { useLibraryFilters } from '../src/features/lists/useLibraryFilters';
import { useListsQuery } from '../src/features/lists/queries';
import type { LibraryFilterOptions, LibraryQuery, ListEntry } from '../src/features/lists/types';
import ListsPage from '../src/features/lists/ListsPage.vue';
import { http } from '../src/lib/http';
import { queryClient } from '../src/lib/query';

function entry(id: number, title: string): ListEntry {
  return {
    id,
    user_id: 1,
    franchise_id: id,
    franchise: { id, title },
    status_id: null,
    status: null,
    progress: null,
    score: null,
    score_manual: false,
    favorite: false,
    visibility: 'private',
  };
}
const entries = [entry(2, 'Zeta'), entry(1, 'Alpha')];
const metadata: LibraryFilterOptions = {
  statuses: [{ value: 238, label: 'On Hold' }],
  visibilities: [],
  list_sorts: [
    { value: 'updated_at', label: 'Updated at' },
    { value: 'score', label: 'Score' },
    { value: 'title', label: 'Title' },
  ],
  season_sorts: [],
};
const result = { data: entries, meta: { current_page: 2, last_page: 3, per_page: 25, total: 60 } };

async function setupRouter(url = '/minha-lista') {
  const router = createRouter({
    history: createMemoryHistory(),
    routes: ['/minha-lista', '/explorar', '/listas/:id'].map((path) => ({
      path,
      component: { render: () => null },
    })),
  });
  await router.push(url);
  await router.isReady();
  return router;
}

afterEach(() => {
  queryClient.clear();
  vi.useRealTimers();
  vi.restoreAllMocks();
});

describe('library filters and sorting', () => {
  it('uses real status IDs and only the sort fields advertised by the API', () => {
    expect(libraryStatusOptions(metadata.statuses)).toEqual([
      { value: '238', label: 'Em pausa' },
      { value: 'none', label: 'Sem status' },
    ]);
    expect(librarySortOptions()).toEqual([]);
    expect(librarySortOptions(metadata.list_sorts)).toEqual([
      { value: 'updated_at:desc', label: 'Atualizadas recentemente' },
      { value: 'updated_at:asc', label: 'Atualizadas há mais tempo' },
      { value: 'score:desc', label: 'Maior nota' },
      { value: 'score:asc', label: 'Menor nota' },
      { value: 'title:desc', label: 'Título original (Z–A)' },
      { value: 'title:asc', label: 'Título original (A–Z)' },
    ]);
  });

  it('debounces search, resets pagination and preserves sorting when clearing filters', async () => {
    vi.useFakeTimers({ toFake: ['setTimeout', 'clearTimeout'] });
    const router = await setupRouter(
      '/minha-lista?page=2&editar=1&q=cowboy&status_id=238&sort=score&order=asc',
    );
    let filters!: ReturnType<typeof useLibraryFilters>;
    const wrapper = mount(
      defineComponent({
        setup() {
          filters = useLibraryFilters();
          return () => h('div');
        },
      }),
      { global: { plugins: [router] } },
    );
    expect(filters.search.value).toBe('cowboy');
    expect(filters.sorting.value).toBe('score:asc');
    filters.search.value = 'Frieren';
    await nextTick();
    await vi.advanceTimersByTimeAsync(349);
    expect(router.currentRoute.value.query.q).toBe('cowboy');
    await vi.advanceTimersByTimeAsync(1);
    await flushPromises();
    expect(router.currentRoute.value.query).toEqual({
      editar: '1',
      q: 'Frieren',
      status_id: '238',
      sort: 'score',
      order: 'asc',
    });
    filters.clear();
    await flushPromises();
    await vi.advanceTimersByTimeAsync(350);
    expect(router.currentRoute.value.query).toEqual({ editar: '1', sort: 'score', order: 'asc' });
    await router.push('/minha-lista?page=2&q=original&status_id=none&sort=title&order=desc');
    await flushPromises();
    expect(filters.search.value).toBe('original');
    expect(filters.sorting.value).toBe('title:desc');
    const replace = vi.spyOn(router, 'replace');
    filters.search.value = 'must not navigate after leaving';
    await nextTick();
    wrapper.unmount();
    await vi.advanceTimersByTimeAsync(350);
    expect(replace).not.toHaveBeenCalled();
  });

  it('applies a pending search and sort atomically, keeping other URL state', async () => {
    vi.useFakeTimers({ toFake: ['setTimeout', 'clearTimeout'] });
    const router = await setupRouter('/minha-lista?page=3&editar=1&status_id=none');
    let filters!: ReturnType<typeof useLibraryFilters>;
    const wrapper = mount(
      defineComponent({
        setup() {
          filters = useLibraryFilters();
          return () => h('div');
        },
      }),
      { global: { plugins: [router] } },
    );
    expect(filters.sorting.value).toBe('updated_at:desc');
    filters.search.value = '  Samurai  ';
    await nextTick();
    filters.sorting.value = 'title:asc';
    await flushPromises();
    expect(router.currentRoute.value.query).toEqual({
      editar: '1',
      status_id: 'none',
      q: 'Samurai',
      sort: 'title',
      order: 'asc',
    });
    const replace = vi.spyOn(router, 'replace');
    await vi.advanceTimersByTimeAsync(350);
    expect(replace).not.toHaveBeenCalled();
    wrapper.unmount();
  });

  it('preserves the server result order, season-title matches and global pagination', async () => {
    const router = await setupRouter('/minha-lista?page=2&q=season%20title&sort=score&order=desc');
    const get = vi.spyOn(http, 'get').mockImplementation(
      async (url) =>
        ({
          data: url.endsWith('/filters') ? { data: metadata } : result,
        }) as AxiosResponse,
    );
    const wrapper = mount(ListsPage, {
      global: { plugins: [router, [VueQueryPlugin, { queryClient }]] },
    });
    await flushPromises();
    const calls = get.mock.calls.filter(([url]) => url === '/api/v1/anime/lists');
    expect(calls[0]?.[1]?.params).toEqual({
      page: 2,
      q: 'season title',
      status_id: undefined,
      sort: 'score',
      order: 'desc',
    });
    expect(
      wrapper.findAll('.library-row').map((row) => row.find('a[aria-label]').attributes('href')),
    ).toEqual(['/franquias/2', '/franquias/1']);
    expect(wrapper.text()).not.toContain('Nenhuma obra encontrada');
    expect(wrapper.text()).toContain('60 obras');
    expect(wrapper.find('nav[aria-label="Paginação"]').text()).toContain('2 de 3');
    wrapper.unmount();
  });

  it('cancels superseded requests and keeps each sorting in a separate cache entry', async () => {
    const filters = ref<LibraryQuery>({ sort: 'score', order: 'desc' });
    const get = vi.spyOn(http, 'get').mockImplementation(() => new Promise(() => {}));
    const wrapper = mount(
      defineComponent({
        setup() {
          useListsQuery(ref(1), filters);
          return () => h('div');
        },
      }),
      { global: { plugins: [[VueQueryPlugin, { queryClient }]] } },
    );
    await flushPromises();
    const signal = get.mock.calls[0]?.[1]?.signal;
    filters.value = { sort: 'title', order: 'asc' };
    await flushPromises();
    expect(signal?.aborted).toBe(true);
    expect(get).toHaveBeenCalledTimes(2);
    expect(get.mock.calls[1]?.[1]?.params).toMatchObject({ sort: 'title', order: 'asc' });
    expect(queryClient.getQueryCache().findAll({ queryKey: ['lists'] })).toHaveLength(2);
    wrapper.unmount();
  });

  it('respects Retry-After even when sorting changes during the cooldown', async () => {
    vi.useFakeTimers({ toFake: ['setInterval', 'clearInterval', 'Date'] });
    const filters = ref<LibraryQuery>({ sort: 'updated_at', order: 'desc' });
    const error = new AxiosError('Too many requests', undefined, undefined, undefined, {
      status: 429,
      statusText: 'Too Many Requests',
      config: { headers: new AxiosHeaders() },
      headers: { 'retry-after': '2' },
      data: {},
    });
    const get = vi
      .spyOn(http, 'get')
      .mockRejectedValueOnce(error)
      .mockResolvedValue({ data: result } as AxiosResponse);
    let query!: ReturnType<typeof useListsQuery>;
    const wrapper = mount(
      defineComponent({
        setup() {
          query = useListsQuery(ref(1), filters);
          return () => h('div');
        },
      }),
      { global: { plugins: [[VueQueryPlugin, { queryClient }]] } },
    );
    await flushPromises();
    expect(query.remaining.value).toBe(2);
    filters.value = { sort: 'score', order: 'asc' };
    await flushPromises();
    await vi.advanceTimersByTimeAsync(1999);
    expect(get).toHaveBeenCalledTimes(1);
    await vi.advanceTimersByTimeAsync(1);
    await flushPromises();
    expect(query.remaining.value).toBe(0);
    expect(get).toHaveBeenCalledTimes(2);
    expect(get.mock.calls[1]?.[1]?.params).toMatchObject({ sort: 'score', order: 'asc' });
    wrapper.unmount();
  });
});
