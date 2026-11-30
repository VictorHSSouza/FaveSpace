import { computed } from 'vue';
import { queryText, useSearchQuery } from '../../lib/routeState';
import { useRoute, useRouter, type LocationQueryRaw } from 'vue-router';
import { listSortField, librarySortLabel } from './filters';
import type { LibraryQuery } from './types';

export function useLibraryFilters() {
  const route = useRoute();
  const router = useRouter();
  const { search, submit, cancel } = useSearchQuery();
  const params = computed<LibraryQuery>(() => ({
    q: queryText(route.query.q) || undefined,
    status_id: queryText(route.query.status_id) || undefined,
    sort: listSortField(queryText(route.query.sort)),
    order: queryText(route.query.order) === 'asc' ? 'asc' : 'desc',
  }));
  function update(patch: LocationQueryRaw) {
    cancel();
    void router.replace({
      query: { ...route.query, q: search.value.trim() || undefined, ...patch, page: undefined },
    });
  }
  const status = computed({
    get: () => params.value.status_id ?? '',
    set: (value: string) => {
      if (value !== status.value) update({ status_id: value || undefined });
    },
  });
  const sorting = computed({
    get: () => `${params.value.sort}:${params.value.order}`,
    set: (value: string) => {
      if (value === sorting.value) return;
      const [field, direction] = value.split(':');
      update({ sort: listSortField(field ?? ''), order: direction === 'asc' ? 'asc' : 'desc' });
    },
  });
  const sortLabel = computed(() => librarySortLabel(params.value.sort, params.value.order));
  const active = computed(() => Boolean(params.value.q || params.value.status_id));
  const canClear = computed(() => Boolean(search.value.trim() || active.value));

  function clear() {
    search.value = '';
    update({ q: undefined, status_id: undefined });
  }
  return { search, status, sorting, sortLabel, params, active, canClear, submit, clear };
}
