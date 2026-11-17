import { afterEach, describe, expect, it, vi } from 'vitest';
import { defineComponent, h, nextTick } from 'vue';
import { mount, flushPromises } from '@vue/test-utils';
import { createMemoryHistory, createRouter } from 'vue-router';
import { VueQueryPlugin } from '@tanstack/vue-query';
import { filterLibrary, libraryStatusOptions } from '../src/features/lists/filters';
import { useLibraryFilters } from '../src/features/lists/useLibraryFilters';
import type { ListEntry } from '../src/features/lists/types';
import ListsPage from '../src/features/lists/ListsPage.vue';
import { http } from '../src/lib/http';
import { queryClient } from '../src/lib/query';
import type { AxiosResponse } from 'axios';

function entry(
  id: number,
  title: string,
  english: string | null,
  statusId: number | null,
): ListEntry {
  return {
    id,
    user_id: 1,
    franchise_id: id,
    franchise: { id, title, title_english: english },
    status_id: statusId,
    status:
      statusId == null
        ? null
        : { id: statusId, status: statusId === 73 ? 'Watching' : 'Completed' },
    progress: null,
    score: null,
    score_manual: false,
    favorite: false,
    visibility: 'private',
  };
}
const entries = [
  entry(1, 'Sōsō no Frieren', 'Frieren: Beyond Journey’s End', 73),
  entry(2, 'Cowboy Bebop', 'Cowboy Bebop', 91),
  entry(3, 'Obra sem status', null, null),
];

afterEach(() => {
  queryClient.clear();
  vi.useRealTimers();
  vi.restoreAllMocks();
});

describe('library filtering', () => {
  it('matches original and English titles regardless of accents, case and word order', () => {
    expect(
      filterLibrary(entries, { search: ' SOso   FRIEREN ', status: '' }).map((x) => x.id),
    ).toEqual([1]);
    expect(
      filterLibrary(entries, { search: 'beyond frieren', status: '' }).map((x) => x.id),
    ).toEqual([1]);
    expect(filterLibrary(entries, { search: 'inexistente', status: '' })).toEqual([]);
  });

  it('combines title and real status IDs and handles entries without status', () => {
    expect(filterLibrary(entries, { search: 'cowboy', status: '73' })).toEqual([]);
    expect(filterLibrary(entries, { search: 'cowboy', status: '91' }).map((x) => x.id)).toEqual([
      2,
    ]);
    expect(filterLibrary(entries, { search: '', status: 'none' }).map((x) => x.id)).toEqual([3]);
    expect(filterLibrary(entries, { search: '', status: '' })).toEqual(entries);
  });

  it('uses API statuses and falls back to distinct statuses actually present on the page', () => {
    const statuses = [{ id: 238, status: 'On Hold' }];
    expect(libraryStatusOptions(entries, statuses)).toEqual([
      { value: '238', label: 'Em pausa' },
      { value: 'none', label: 'Sem status' },
    ]);
    for (const fallback of [undefined, []]) {
      expect(libraryStatusOptions([...entries, entries[0]!], fallback).map((x) => x.value)).toEqual(
        ['73', '91', 'none'],
      );
    }
  });

  it('debounces search, restores the URL and clears filters without changing the page', async () => {
    vi.useFakeTimers({ toFake: ['setTimeout', 'clearTimeout'] });
    const router = createRouter({
      history: createMemoryHistory(),
      routes: [{ path: '/minha-lista', component: { render: () => null } }],
    });
    await router.push('/minha-lista?page=2&editar=1&q=cowboy&status_id=91');
    await router.isReady();
    let filters!: ReturnType<typeof useLibraryFilters>;
    const wrapper = mount(
      defineComponent({
        setup() {
          filters = useLibraryFilters(
            () => entries,
            () => undefined,
          );
          return () => h('div');
        },
      }),
      { global: { plugins: [router] } },
    );
    expect(filters.search.value).toBe('cowboy');
    expect(filters.filtered.value.map((x) => x.id)).toEqual([2]);
    filters.search.value = 'Frieren';
    await nextTick();
    await vi.advanceTimersByTimeAsync(349);
    expect(router.currentRoute.value.query.q).toBe('cowboy');
    await vi.advanceTimersByTimeAsync(1);
    await flushPromises();
    expect(router.currentRoute.value.query).toMatchObject({
      page: '2',
      editar: '1',
      q: 'Frieren',
      status_id: '91',
    });
    filters.clear();
    await flushPromises();
    await vi.advanceTimersByTimeAsync(350);
    expect(router.currentRoute.value.query).toEqual({ page: '2', editar: '1' });
    expect(filters.filtered.value).toEqual(entries);
    await router.push('/minha-lista?page=2&q=original&status_id=none');
    await flushPromises();
    expect(filters.search.value).toBe('original');
    const replace = vi.spyOn(router, 'replace');
    filters.search.value = 'must not navigate after leaving';
    await nextTick();
    wrapper.unmount();
    await vi.advanceTimersByTimeAsync(350);
    expect(replace).not.toHaveBeenCalled();
  });

  it('keeps pagination available when filters have no matches on the current page', async () => {
    const router = createRouter({
      history: createMemoryHistory(),
      routes: [
        { path: '/minha-lista', component: { render: () => null } },
        { path: '/explorar', component: { render: () => null } },
      ],
    });
    await router.push('/minha-lista?page=2&q=inexistente');
    await router.isReady();
    vi.spyOn(http, 'get').mockImplementation(
      async (url) =>
        ({
          data: url.endsWith('/statuses')
            ? { data: [] }
            : { data: entries, meta: { current_page: 2, last_page: 3, per_page: 25, total: 60 } },
        }) as AxiosResponse,
    );
    const wrapper = mount(ListsPage, {
      global: { plugins: [router, [VueQueryPlugin, { queryClient }]] },
    });
    await flushPromises();
    expect(wrapper.text()).toContain('Nenhuma obra encontrada nesta página');
    expect(wrapper.find('nav[aria-label="Paginação"]').exists()).toBe(true);
    expect(wrapper.text()).toContain('2 de 3');
    expect(wrapper.findAll('.library-row')).toHaveLength(0);
    wrapper.unmount();
  });
});
