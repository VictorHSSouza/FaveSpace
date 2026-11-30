import { useQuery } from '@tanstack/vue-query';
import { computed, watch, type Ref } from 'vue';
import { useCooldown } from '../../lib/cooldown';
import type { LibraryQuery } from './types';

import * as api from './api';

export const queryKeys = {
  lists: (currentPage: Ref<number>, filters: Ref<LibraryQuery>) =>
    ['lists', currentPage, filters] as const,
  filters: () => ['list-filters'] as const,
  list: (id: number) => ['list', id] as const,
  statuses: () => ['statuses'] as const,
  history: (
    props: { listId: number; seasonId?: number },
    kind: Ref<'reviews' | 'scores'>,
    currentPage: Ref<number>,
  ) => ['history', props.listId, props.seasonId, kind, currentPage] as const,
};

export function useListsQuery(currentPage: Ref<number>, filters: Ref<LibraryQuery>) {
  const { remaining, apply } = useCooldown();
  const query = useQuery({
    queryKey: queryKeys.lists(currentPage, filters),
    queryFn: ({ signal }) => api.getLists(currentPage.value, filters.value, signal),
    enabled: computed(() => remaining.value === 0),
  });
  watch(query.error, apply);
  return { ...query, remaining };
}

export function useLibraryOptionsQuery() {
  return useQuery({
    queryKey: queryKeys.filters(),
    queryFn: ({ signal }) => api.getLibraryOptions(signal),
    staleTime: 300000,
    refetchOnMount: true,
    refetchOnWindowFocus: false,
  });
}

export function useListQuery(id: number) {
  return useQuery({
    queryKey: queryKeys.list(id),
    queryFn: ({ signal }) => api.getList(id, signal),
  });
}

export function useOwnListQuery(franchiseId: Ref<number | undefined>) {
  return useQuery({
    queryKey: ['lists', 'own-franchise', franchiseId],
    queryFn: async ({ signal }) => {
      const result = await api.getLists(
        1,
        { franchise_id: franchiseId.value, sort: 'updated_at', order: 'desc' },
        signal,
      );
      return result.data.find((entry) => entry.franchise_id === franchiseId.value) ?? null;
    },
    enabled: computed(
      () => Number.isSafeInteger(franchiseId.value) && Number(franchiseId.value) > 0,
    ),
  });
}

export function useStatusesQuery() {
  return useQuery({
    queryKey: queryKeys.statuses(),
    queryFn: ({ signal }) => api.getStatuses(signal),
    staleTime: Infinity,
  });
}

export function useHistoryQuery(
  props: { listId: number; seasonId?: number },
  kind: Ref<'reviews' | 'scores'>,
  currentPage: Ref<number>,
) {
  return useQuery({
    queryKey: queryKeys.history(props, kind, currentPage),
    queryFn: ({ signal }) =>
      api.getHistory(props.listId, props.seasonId, kind.value, currentPage.value, signal),
  });
}
