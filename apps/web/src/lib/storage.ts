import { ref, watch, type Ref } from 'vue';

/** ref persistido no localStorage, com validação do valor salvo. */
export function useStoredRef<T extends string | boolean>(
  key: string,
  fallback: T,
  isValid: (value: unknown) => value is T = (value): value is T => typeof value === typeof fallback,
): Ref<T> {
  let initial = fallback;
  try {
    const raw = localStorage.getItem(key);
    const parsed = raw === null ? null : JSON.parse(raw);
    if (isValid(parsed)) initial = parsed;
  } catch {
    /* valor inválido ou armazenamento indisponível */
  }
  const state = ref(initial) as Ref<T>;
  watch(state, (value) => {
    try {
      localStorage.setItem(key, JSON.stringify(value));
    } catch {
      /* ignora */
    }
  });
  return state;
}
