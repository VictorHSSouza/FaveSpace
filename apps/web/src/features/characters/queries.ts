import { useQuery } from '@tanstack/vue-query';
import { computed, type Ref } from 'vue';
import type { CharacterFilters } from './types';
import * as api from './api';
export const useCharacter = (id: number) =>
  useQuery({ queryKey: ['characters', id], queryFn: ({ signal }) => api.getCharacter(id, signal) });
export const useCharacterCatalog = (
  currentPage: Ref<number>,
  search: Ref<string>,
  enabled: Ref<boolean>,
) =>
  useQuery({
    queryKey: ['characters', 'catalog', currentPage, search],
    enabled,
    queryFn: ({ signal }) => api.getCharacterCatalog(currentPage.value, search.value, signal),
  });
export const useCharacterLibrary = (
  currentPage: Ref<number>,
  filters: Ref<CharacterFilters>,
  enabled: Ref<boolean> = computed(() => true),
) =>
  useQuery({
    queryKey: ['character-lists', currentPage, filters],
    enabled,
    queryFn: ({ signal }) => api.getCharacterLibrary(currentPage.value, filters.value, signal),
  });
export const useCharacterHistory = (id: number, currentPage: Ref<number>) =>
  useQuery({
    queryKey: ['history', 'character', id, currentPage],
    queryFn: ({ signal }) => api.characterHistory(id, currentPage.value, signal),
  });
export const useOwnCharacterEntry = (id: number, name: Ref<string | undefined>) =>
  useQuery({
    queryKey: ['character-lists', 'own', id],
    enabled: computed(() => !!name.value),
    queryFn: ({ signal }) => api.getOwnCharacterEntry(id, name.value!, signal),
  });

export const useUserCharacters = (id: number, currentPage: Ref<number>) =>
  useQuery({
    queryKey: ['character-lists', 'profile', id, currentPage],
    queryFn: ({ signal }) => api.getUserCharacters(id, currentPage.value, signal),
  });
