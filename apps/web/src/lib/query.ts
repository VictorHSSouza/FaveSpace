import { QueryCache, QueryClient } from '@tanstack/vue-query';
import { statusOf } from './http';
export const queryClient = new QueryClient({
  queryCache: new QueryCache({
    onError(error, query) {
      if ([401, 403, 404].includes(statusOf(error) ?? 0))
        query.setState({ data: undefined, dataUpdatedAt: 0 });
    },
  }),
  defaultOptions: {
    queries: {
      staleTime: 30000,
      retry: false,
      refetchOnWindowFocus: true,
      refetchOnMount: 'always',
    },
    mutations: { retry: false },
  },
});
export async function changed(...keys: string[]) {
  await queryClient.invalidateQueries({
    predicate: (query) => keys.includes(String(query.queryKey[0])),
  });
}
export async function resetSocialCache() {
  await queryClient.cancelQueries();
  await queryClient.resetQueries({
    predicate: (query) => !['session', 'statuses'].includes(String(query.queryKey[0])),
  });
}
