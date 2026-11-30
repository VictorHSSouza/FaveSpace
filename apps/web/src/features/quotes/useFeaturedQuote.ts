import { computed, ref, watch } from 'vue';
import { useQuery, useQueryClient } from '@tanstack/vue-query';
import { featuredQuoteSource } from './api';
import type { FeaturedQuote, FeaturedQuoteLoader } from './types';
import { useCooldown } from '../../lib/cooldown';
export function useFeaturedQuote(loader: FeaturedQuoteLoader | undefined = featuredQuoteSource) {
  const client = useQueryClient();
  const key = ['quotes', 'featured', 'pt-BR'];
  const excludeId = ref<number>();
  const noAlternative = ref(false);
  const requesting = ref(false);
  const { remaining, apply } = useCooldown();
  const query = useQuery<FeaturedQuote | null>({
    queryKey: key,
    enabled: !!loader,
    staleTime: Infinity,
    refetchOnWindowFocus: false,
    refetchOnMount: false,
    retry: false,
    queryFn: async ({ signal }) => {
      const next = await loader!({ language: 'pt-BR', excludeId: excludeId.value, signal });
      if (next && (next.is_spoiler || next.language !== 'pt-BR'))
        throw new Error('Esta citação não pode ser exibida no destaque.');
      const previous = client.getQueryData<FeaturedQuote | null>(key);
      if (!next && previous) {
        noAlternative.value = true;
        return previous;
      }
      return next;
    },
  });
  watch(query.error, apply);
  function another() {
    if (!loader || requesting.value || query.isFetching.value || remaining.value) return;
    requesting.value = true;
    excludeId.value = query.data.value?.id;
    noAlternative.value = false;
    return query.refetch().finally(() => {
      requesting.value = false;
    });
  }
  return {
    quote: query.data,
    error: query.error,
    loading: computed(() => !!loader && query.isPending.value),
    busy: computed(() => requesting.value || query.isFetching.value || remaining.value > 0),
    available: !!loader,
    noAlternative,
    remaining,
    another,
  };
}
