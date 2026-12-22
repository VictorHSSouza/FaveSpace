import { ref } from 'vue';
import { authApi } from '@/api';

const providers = ref<{ google: boolean } | null>(null);
let loading: Promise<void> | null = null;

/** Formas de entrar ligadas no servidor; buscadas uma vez por visita. Sem resposta, só a senha. */
export function useAuthProviders() {
  if (!providers.value && !loading)
    loading = authApi
      .providers()
      .then((data) => {
        providers.value = data;
      })
      .catch(() => {
        loading = null;
      });
  return providers;
}
