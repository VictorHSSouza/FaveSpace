import { onScopeDispose, ref } from 'vue';
import { notificationApi } from '@/api';
import { checkAchievements } from './useAchievements';

/** Contador de não lidas, compartilhado entre o sininho e a página de notificações. */
const unread = ref(0);
let watchers = 0;
let timer: number | undefined;

async function refresh() {
  void checkAchievements();
  try {
    unread.value = await notificationApi.unreadCount();
  } catch {
    // Sem rede ou sessão expirada: mantém o último valor; o próximo ciclo tenta de novo.
  }
}

function onVisible() {
  if (document.visibilityState === 'visible') void refresh();
}

/**
 * Acesso ao contador. Com `poll`, atualiza a cada minuto e quando a aba volta ao foco
 * (um único intervalo, mesmo com vários componentes pedindo).
 */
export function useNotifications(options: { poll?: boolean } = {}) {
  if (options.poll) {
    if (watchers++ === 0) {
      void refresh();
      timer = window.setInterval(refresh, 60_000);
      document.addEventListener('visibilitychange', onVisible);
    }
    onScopeDispose(() => {
      if (--watchers > 0) return;
      window.clearInterval(timer);
      document.removeEventListener('visibilitychange', onVisible);
    });
  }

  async function markRead(id: string) {
    unread.value = Math.max(0, unread.value - 1);
    await notificationApi.read(id).catch(refresh);
  }

  async function markAllRead() {
    unread.value = 0;
    await notificationApi.readAll().catch(refresh);
  }

  return { unread, refresh, markRead, markAllRead };
}
