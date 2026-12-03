import { computed, ref, watch } from 'vue';
import { quoteAdminApi } from '@/api';
import { useSession } from './useSession';

/**
 * A API não expõe papéis/permissões do usuário, então a área de administração é
 * descoberta perguntando à própria rota protegida: 403 = não é admin.
 * O resultado é guardado por usuário (estado global).
 */
const checkedFor = ref<number | null>(null);
const allowed = ref(false);
let pending: Promise<void> | undefined;

async function check(userId: number) {
  try {
    await quoteAdminApi.list(1);
    allowed.value = true;
  } catch {
    allowed.value = false;
  } finally {
    checkedFor.value = userId;
    pending = undefined;
  }
}

export function useAdmin() {
  const { user } = useSession();
  watch(
    () => user.value?.id,
    (id) => {
      if (!id) {
        allowed.value = false;
        checkedFor.value = null;
      } else if (checkedFor.value !== id && !pending) pending = check(id);
    },
    { immediate: true },
  );
  return {
    isAdmin: computed(() => allowed.value && checkedFor.value === user.value?.id),
    /** Espera a verificação (usado pela guarda de rota). */
    ready: () => pending ?? Promise.resolve(),
  };
}
