import { computed, onUnmounted, ref } from 'vue';
import { retryDelay, statusOf } from './http';
import { queryClient } from './query';
export function useAction() {
  const pending = ref(false),
    error = ref<unknown>(),
    remaining = ref(0);
  let timer: ReturnType<typeof setInterval> | undefined;
  onUnmounted(() => clearInterval(timer));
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
      if (statusOf(caught) === 429) {
        clearInterval(timer);
        const end = Date.now() + (retryDelay(caught) || 60) * 1000;
        remaining.value = Math.ceil((end - Date.now()) / 1000);
        timer = setInterval(() => {
          remaining.value = Math.max(0, Math.ceil((end - Date.now()) / 1000));
          if (!remaining.value) clearInterval(timer);
        }, 1000);
      }
      return false;
    } finally {
      pending.value = false;
    }
  }
  return { busy, error, remaining, run };
}
