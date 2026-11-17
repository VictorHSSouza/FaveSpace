import { useQuery } from '@tanstack/vue-query';
import { type Ref } from 'vue';
import type { RouteLocationNormalizedLoaded } from 'vue-router';

import * as api from './api';

export const queryKeys = {
  catalog: (
    kind: Ref<'anime' | 'franchise'>,
    route: RouteLocationNormalizedLoaded,
    currentPage: Ref<number>,
  ) => ['catalog', kind, () => route.query.q, currentPage] as const,
  catalogDetail: (isAnime: boolean, id: number) => ['catalog-detail', isAnime, id] as const,
};

export function useCatalogQuery(
  kind: Ref<'anime' | 'franchise'>,
  route: RouteLocationNormalizedLoaded,
  currentPage: Ref<number>,
) {
  return useQuery({
    queryKey: queryKeys.catalog(kind, route, currentPage),
    queryFn: ({ signal }) =>
      api.searchCatalog(kind.value, route.query.q, currentPage.value, signal),
  });
}

export function useCatalogDetailQuery(isAnime: boolean, id: number) {
  return useQuery({
    queryKey: queryKeys.catalogDetail(isAnime, id),
    queryFn: ({ signal }) => api.getCatalogDetail(isAnime ? 'anime' : 'franchise', id, signal),
  });
}
