import { useQuery } from '@tanstack/vue-query';
import { computed, type Ref } from 'vue';

import * as api from './api';

export const queryKeys = {
  reports: (currentPage: Ref<number>) => ['moderation', 'reports', currentPage] as const,
  moderationEvents: (filters: Ref<Record<string, string>>, currentPage: Ref<number>) =>
    ['moderation', 'events', filters, currentPage] as const,
};

export function useReportsQuery(
  currentPage: Ref<number>,
  allowed: Ref<boolean>,
  tab: Ref<'reports' | 'events' | 'accounts'>,
) {
  return useQuery({
    queryKey: queryKeys.reports(currentPage),
    queryFn: ({ signal }) => api.getReports(currentPage.value, signal),
    enabled: computed(() => allowed.value && tab.value === 'reports'),
  });
}

export function useModerationEventsQuery(
  filters: Ref<Record<string, string>>,
  currentPage: Ref<number>,
  allowed: Ref<boolean>,
  tab: Ref<'reports' | 'events' | 'accounts'>,
) {
  return useQuery({
    queryKey: queryKeys.moderationEvents(filters, currentPage),
    queryFn: ({ signal }) => api.getEvents(filters.value, currentPage.value, signal),
    enabled: computed(() => allowed.value && tab.value === 'events'),
  });
}
