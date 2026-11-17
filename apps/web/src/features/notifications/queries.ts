import { useQuery } from '@tanstack/vue-query';
import { type Ref } from 'vue';

import * as api from './api';

export const queryKeys = {
  notifications: (currentPage: Ref<number>) => ['notifications', currentPage] as const,
};

export function useNotificationsQuery(currentPage: Ref<number>) {
  return useQuery({
    queryKey: queryKeys.notifications(currentPage),
    queryFn: ({ signal }) => api.getNotifications(currentPage.value, signal),
  });
}
