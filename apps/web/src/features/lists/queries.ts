import { useQuery } from '@tanstack/vue-query';
import { computed, onUnmounted, ref, watch, type Ref } from 'vue';
import { retryDelay, statusOf } from '../../lib/http';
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
  const remaining = ref(0);
  let timer: ReturnType<typeof setInterval> | undefined;
  const query = useQuery({
    queryKey: queryKeys.lists(currentPage, filters),
    queryFn: ({ signal }) => api.getLists(currentPage.value, filters.value, signal),
    enabled: computed(() => remaining.value === 0),
  });
  watch(query.error, (error) => {
    if (statusOf(error) !== 429) return;
    const deadline = Date.now() + (retryDelay(error) || 60) * 1000;
    clearInterval(timer);
    remaining.value = Math.ceil((deadline - Date.now()) / 1000);
    timer = setInterval(() => {
      remaining.value = Math.max(0, Math.ceil((deadline - Date.now()) / 1000));
      if (!remaining.value) clearInterval(timer);
    }, 1000);
  });
  onUnmounted(() => clearInterval(timer));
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
