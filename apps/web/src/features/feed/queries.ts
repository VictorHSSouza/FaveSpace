import { useInfiniteQuery } from '@tanstack/vue-query';

import * as api from './api';

export const queryKeys = {
  feed: () => ['feed'] as const,
};

export function useFeedQuery() {
  return useInfiniteQuery({
    queryKey: queryKeys.feed(),
    initialPageParam: 1,
    queryFn: ({ pageParam, signal }) => api.getFeed(pageParam, signal),
    getNextPageParam: (last) =>
      last.meta.current_page < last.meta.last_page ? last.meta.current_page + 1 : undefined,
  });
}
