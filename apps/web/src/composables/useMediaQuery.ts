import { onBeforeUnmount, ref } from 'vue';

/** Se a consulta de mídia vale agora, acompanhando as mudanças (girar a tela, redimensionar). */
export function useMediaQuery(query: string) {
  const media = window.matchMedia?.(query);
  const matches = ref(media?.matches ?? false);
  const update = (event: MediaQueryListEvent) => (matches.value = event.matches);
  media?.addEventListener('change', update);
  onBeforeUnmount(() => media?.removeEventListener('change', update));
  return matches;
}
