import { computed, ref } from 'vue';
import { useSession } from './useSession';

const adjusting = ref(false);
/** Sobe a cada conclusão, para o Explorar recarregar as sugestões. */
const version = ref(0);

/** Primeiro acesso em janela: abre sozinho para conta nova e pelo "Ajustar meus gostos". */
export function useOnboarding() {
  const session = useSession();
  const pending = computed(() => session.user.value?.onboarded_at === null);
  return {
    pending,
    open: computed(() => pending.value || adjusting.value),
    version,
    start() {
      adjusting.value = true;
    },
    done() {
      adjusting.value = false;
      version.value++;
    },
  };
}
