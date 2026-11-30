import { onScopeDispose, ref } from 'vue';
import { retryDelay, statusOf } from './http';

export function useCooldown() {
  const remaining = ref(0);
  let timer: ReturnType<typeof setInterval> | undefined;
  function apply(error: unknown) {
    if (statusOf(error) !== 429) return;
    clearInterval(timer);
    const end = Date.now() + (retryDelay(error) || 60) * 1000;
    const tick = () => {
      remaining.value = Math.max(0, Math.ceil((end - Date.now()) / 1000));
      if (!remaining.value) clearInterval(timer);
    };
    tick();
    timer = setInterval(tick, 1000);
  }
  onScopeDispose(() => clearInterval(timer));
  return { remaining, apply };
}
