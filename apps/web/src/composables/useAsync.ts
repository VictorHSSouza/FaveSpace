import { onScopeDispose, ref, shallowRef, watch, type WatchSource } from 'vue';
import { errorMessage, isCancelled } from '@/lib/http';

/**
 * Carrega dados assíncronos com estado de loading/erro, cancelando a requisição
 * anterior quando as dependências mudam.
 */
export function useAsync<T>(
  loader: (signal: AbortSignal) => Promise<T>,
  options: { watch?: WatchSource[]; immediate?: boolean } = {},
) {
  const data = shallowRef<T>();
  const loading = ref(false);
  const error = ref('');
  let controller: AbortController | undefined;

  async function run() {
    controller?.abort();
    const current = (controller = new AbortController());
    loading.value = true;
    error.value = '';
    try {
      const result = await loader(current.signal);
      if (current !== controller) return;
      data.value = result;
    } catch (reason) {
      // Cancelado por outra busca, ao fechar a tela ou ao sair da conta: nada a mostrar.
      if (current !== controller || isCancelled(reason)) return;
      error.value = errorMessage(reason);
    }
    loading.value = false;
  }

  if (options.watch?.length) watch(options.watch, run, { deep: true });
  if (options.immediate !== false) void run();
  onScopeDispose(() => controller?.abort());

  return { data, loading, error, reload: run };
}

/** Executa uma ação (POST/PATCH...) expondo pending/erro/erros por campo. */
export function useAction<A extends unknown[], R>(action: (...args: A) => Promise<R>) {
  const pending = ref(false);
  const error = ref('');
  const fields = ref<Record<string, string[]>>({});

  async function run(...args: A): Promise<R | undefined> {
    pending.value = true;
    error.value = '';
    fields.value = {};
    try {
      return await action(...args);
    } catch (reason) {
      error.value = errorMessage(reason);
      fields.value = (reason as { fields?: Record<string, string[]> })?.fields ?? {};
      return undefined;
    } finally {
      pending.value = false;
    }
  }

  return { run, pending, error, fields };
}
