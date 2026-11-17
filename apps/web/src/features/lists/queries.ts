import { useQuery } from '@tanstack/vue-query';
import { type Ref } from 'vue';

import * as api from './api';

export const queryKeys = {
  lists: (currentPage: Ref<number>) => ['lists', currentPage] as const,
  list: (id: number) => ['list', id] as const,
  statuses: () => ['statuses'] as const,
  history: (
    props: { listId: number; seasonId?: number },
    kind: Ref<'reviews' | 'scores'>,
    currentPage: Ref<number>,
  ) => ['history', props.listId, props.seasonId, kind, currentPage] as const,
};

export function useListsQuery(currentPage: Ref<number>) {
  return useQuery({
    queryKey: queryKeys.lists(currentPage),
    queryFn: ({ signal }) => api.getLists(currentPage.value, signal),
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
