import { useQuery } from '@tanstack/vue-query';
import type { Ref } from 'vue';
import * as api from './api';
export const useCharacterQuotes = (id: number, currentPage: Ref<number>) =>
  useQuery({
    queryKey: ['quotes', id, currentPage],
    queryFn: ({ signal }) => api.getCharacterQuotes(id, currentPage.value, signal),
  });
