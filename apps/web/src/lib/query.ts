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
export async function changed(...keys: QueryGroup[]) {
  await queryClient.invalidateQueries({
    predicate: (query) => keys.some((key) => key === query.queryKey[0]),
  });
}
export async function resetSocialCache() {
  await queryClient.cancelQueries();
  await queryClient.resetQueries({
    predicate: (query) => !['session', 'statuses'].includes(String(query.queryKey[0])),
  });
}

export type QueryGroup =
  | 'list'
  | 'lists'
  | 'feed'
  | 'history'
  | 'review'
  | 'profile'
  | 'favorites'
  | 'folders'
  | 'notifications'
  | 'catalog-detail'
  | 'catalog'
  | 'comments'
  | 'characters'
  | 'character-lists'
  | 'tiers'
  | 'tier-items'
  | 'quotes';

const cacheEffects = {
  listUpdated: ['list', 'lists', 'feed', 'history', 'review', 'profile', 'tiers', 'tier-items'],
  historyUpdated: ['history', 'list', 'lists', 'feed', 'review'],
  listFavorited: ['list', 'lists', 'favorites', 'folders', 'notifications'],
  listRemoved: ['lists', 'feed', 'favorites'],
  catalogFavorited: ['catalog-detail', 'catalog', 'favorites'],
  reviewInteracted: ['review', 'feed', 'favorites', 'notifications'],
  commentAdded: ['comments', 'review', 'feed', 'notifications'],
  commentChanged: ['comments', 'favorites'],
  commentRemoved: ['comments', 'review', 'feed', 'favorites'],
  favoritesUpdated: ['favorites', 'folders'],
  favoriteRemoved: [
    'favorites',
    'folders',
    'list',
    'lists',
    'catalog',
    'catalog-detail',
    'review',
    'comments',
  ],
  notificationRead: ['notifications'],
} satisfies Record<string, QueryGroup[]>;

export function invalidateAfter(effect: keyof typeof cacheEffects) {
  const keys = cacheEffects[effect];
  return changed(
    ...keys,
    ...(keys.includes('review' as never) || keys.includes('lists' as never)
      ? (['character-lists', 'tiers', 'tier-items'] as const)
      : []),
  );
}
