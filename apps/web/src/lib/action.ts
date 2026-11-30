import { computed, ref } from 'vue';
import { useCooldown } from './cooldown';
import { statusOf } from './http';
import { queryClient } from './query';
export function useAction() {
  const pending = ref(false),
    error = ref<unknown>();
  const { remaining, apply } = useCooldown();
  const busy = computed(() => pending.value || remaining.value > 0);
  async function run(task: () => Promise<unknown>) {
    if (busy.value) return false;
    pending.value = true;
    error.value = undefined;
    try {
      await task();
      return true;
    } catch (caught) {
      error.value = caught;
      if ([403, 404].includes(statusOf(caught) ?? 0)) {
        await queryClient.cancelQueries();
        await queryClient.resetQueries();
      }
      apply(caught);
      return false;
    } finally {
      pending.value = false;
    }
  }
  return { busy, error, remaining, run };
}
