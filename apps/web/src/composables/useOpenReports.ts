import { computed, ref } from 'vue';
import { moderationApi } from '@/api';

const counts = ref<{ content: number; messages: number; profiles: number } | null>(null);

/** Denúncias abertas, para o número no menu de administração. Só para a moderação. */
export function useOpenReports() {
  async function refresh() {
    try {
      counts.value = await moderationApi.open();
    } catch {
      counts.value = null;
    }
  }
  const total = computed(() =>
    counts.value ? counts.value.content + counts.value.messages + counts.value.profiles : 0,
  );
  return { counts, total, refresh };
}
