import { computed, ref } from 'vue';
import { authApi } from '@/api';
import { ApiError } from '@/lib/http';
import type { User } from '@/api/types';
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
    async login(body: { email: string; password: string }) {
      user.value = (await authApi.login(body)).user;
      restored = true;
    },
    async register(body: Parameters<typeof authApi.register>[0]) {
      user.value = (await authApi.register(body)).user;
      restored = true;
    },
    async logout() {
      // Remoções aguardando "Desfazer" precisam chegar à API enquanto a sessão existe.
      await flushPending();
      try {
        await authApi.logout();
      } finally {
        clear();
      }
    },
  };
}
