import { computed, ref, watch } from 'vue';
import { useQuery } from '@tanstack/vue-query';
import { getRandomQuote } from './api';
import type { RandomQuote } from './types';
import { useCooldown } from '../../lib/cooldown';

const language = 'pt-BR';

export function useRandomQuote(characterId?: number) {
  const repeated = ref(false);
  const requesting = ref(false);
  const { remaining, apply } = useCooldown();
  const query = useQuery<RandomQuote | null>({
    queryKey: ['quotes', 'random', language, characterId ?? null],
    enabled: characterId === undefined,
    staleTime: Infinity,
    refetchOnWindowFocus: false,
    refetchOnMount: false,
    refetchOnReconnect: false,
    retry: false,
    queryFn: async ({ signal }) => {
      const next = await getRandomQuote(language, characterId, signal);
      if (
        next &&
        (next.is_spoiler ||
          next.language !== language ||
          next.character.id !== next.character_id ||
          (characterId !== undefined && next.character_id !== characterId))
      ) {
        throw new Error('Esta citação não pode ser exibida no destaque.');
      }
      return next;
    },
  });
  watch(query.error, apply);
  async function draw() {
    if (requesting.value || query.isFetching.value || remaining.value) return;
    const previousId = query.data.value?.id;
    requesting.value = true;
    repeated.value = false;
    try {
      const result = await query.refetch();
      repeated.value = result.isSuccess && !!result.data && result.data.id === previousId;
    } finally {
      requesting.value = false;
    }
  }
  return {
    quote: query.data,
    error: query.error,
    loading: computed(() => query.isFetching.value && !query.data.value),
    busy: computed(() => requesting.value || query.isFetching.value || remaining.value > 0),
    repeated,
    remaining,
    draw,
  };
}
