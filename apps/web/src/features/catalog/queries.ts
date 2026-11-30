import { useQuery } from '@tanstack/vue-query';
import { computed, toValue, type Ref, type MaybeRef } from 'vue';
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

export function useCatalogDetailQuery(isAnime: boolean, id: MaybeRef<number | undefined>) {
  return useQuery({
    queryKey: ['catalog-detail', isAnime, id],
    enabled: computed(() => Number.isSafeInteger(toValue(id)) && Number(toValue(id)) > 0),
    queryFn: ({ signal }) =>
      api.getCatalogDetail(isAnime ? 'anime' : 'franchise', toValue(id)!, signal),
  });
}

export function useCharactersQuery(
  kind: 'anime' | 'franchise',
  id: number,
  active: Ref<boolean>,
  currentPage: Ref<number>,
) {
  return useQuery({
    queryKey: ['characters', kind, id, currentPage],
    enabled: active,
    queryFn: ({ signal }) => api.getCharacters(kind, id, currentPage.value, signal),
  });
}
