import { computed, ref } from 'vue';
import { accountApi, authApi } from '@/api';
import { ApiError, cancelReads } from '@/lib/http';
import type { User } from '@/api/types';
import { checkPushOwner, clearPush, devicePushEndpoint } from './usePush';
import { clearAllDrafts } from '@/lib/onboardingDraft';
import { flushPending } from './useToast';

const user = ref<User | null>(null);
let restoring: Promise<void> | undefined;
let restored = false;

async function restore(force = false) {
  if (restored && !force) return;
  restoring ??= authApi
    .me()
    .then((value) => {
      user.value = value;
      void checkPushOwner(value.id);
    })
    .catch((error) => {
      if (!(error instanceof ApiError && error.status === 401)) throw error;
      user.value = null;
    })
    .finally(() => {
      restored = true;
      restoring = undefined;
    });
  return restoring;
}

function clear() {
  clearAllDrafts();
  user.value = null;
  restored = true;
}

/** Sessão Sanctum do usuário (estado global compartilhado). */
export function useSession() {
  return {
    user,
    isAuthenticated: computed(() => !!user.value),
    isVerified: computed(() => !!user.value?.email_verified_at),
    restore,
    clear,
    /** Devolve se a entrada cancelou uma exclusão de conta pedida. */
    async login(body: Parameters<typeof authApi.login>[0]) {
      const response = await authApi.login(body);
      user.value = response.user;
      void checkPushOwner(user.value.id);
      restored = true;
      return { deletionCancelled: response.deletion_cancelled === true };
    },
    async register(body: Parameters<typeof authApi.register>[0]) {
      user.value = (await authApi.register(body)).user;
      void checkPushOwner(user.value.id);
      restored = true;
    },
    /** Termina o cadastro começado no Google: a API já deixa a conta aberta. */
    async googleRegister(body: Parameters<typeof authApi.googleRegister>[0]) {
      user.value = (await authApi.googleRegister(body)).user;
      void checkPushOwner(user.value.id);
      restored = true;
    },
    /** Se a API recusar, a pessoa continua na conta e a tela mostra o motivo. */
    async logoutAll() {
      await flushPending();
      await authApi.logoutAll();
      cancelReads();
      await clearPush();
      clear();
    },
    /** Pede a exclusão: a API encerra todas as sessões e a conta some para os outros. */
    async requestDeletion(body: Parameters<typeof accountApi.requestDeletion>[0]) {
      await flushPending();
      const response = await accountApi.requestDeletion(body);
      cancelReads();
      await clearPush();
      clear();
      return response.data;
    },
    /** A API encerra todas as sessões: é preciso entrar com a senha nova. */
    async changePassword(body: Parameters<typeof authApi.changePassword>[0]) {
      await flushPending();
      await authApi.changePassword(body);
      cancelReads();
      await clearPush();
      clear();
    },
    async logout() {
      // Remoções aguardando "Desfazer" precisam chegar à API enquanto a sessão existe.
      await flushPending();
      const endpoint = await devicePushEndpoint();
      cancelReads();
      try {
        await authApi.logout(endpoint);
      } finally {
        // De novo: alguma leitura pode ter começado enquanto a API encerrava a sessão.
        cancelReads();
        // Mesmo sem a API, desfazer o cadastro no navegador já interrompe os avisos.
        await clearPush();
        clear();
      }
    },
  };
}
