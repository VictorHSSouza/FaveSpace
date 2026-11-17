import { useQuery } from '@tanstack/vue-query';
import { computed, type Ref } from 'vue';

import * as api from './api';

export const queryKeys = {
  folders: (folderPage: Ref<number>) => ['folders', folderPage] as const,
  catalogFavorites: (type: Ref<string>, folderFilter: Ref<string>, currentPage: Ref<number>) =>
    ['favorites', 'catalog', type, folderFilter, currentPage] as const,
  savedTexts: (textType: Ref<string>, currentPage: Ref<number>) =>
    ['favorites', 'texts', textType, currentPage] as const,
};

export function useFoldersQuery(folderPage: Ref<number>) {
  return useQuery({
    queryKey: queryKeys.folders(folderPage),
    queryFn: ({ signal }) => api.getFolders(folderPage.value, signal),
  });
}

export function useCatalogFavoritesQuery(
  type: Ref<string>,
  folderFilter: Ref<string>,
  currentPage: Ref<number>,
  view: Ref<'catalog' | 'texts' | 'folders'>,
) {
  return useQuery({
    queryKey: queryKeys.catalogFavorites(type, folderFilter, currentPage),
    queryFn: ({ signal }) =>
      api.getCatalogFavorites(currentPage.value, type.value, folderFilter.value, signal),
    enabled: computed(() => view.value === 'catalog'),
  });
}

export function useSavedTextsQuery(
  textType: Ref<string>,
  currentPage: Ref<number>,
  view: Ref<'catalog' | 'texts' | 'folders'>,
) {
  return useQuery({
    queryKey: queryKeys.savedTexts(textType, currentPage),
    queryFn: ({ signal }) => api.getSavedTexts(currentPage.value, textType.value, signal),
    enabled: computed(() => view.value === 'texts'),
  });
}
