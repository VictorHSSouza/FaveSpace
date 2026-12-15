import { computed, onScopeDispose, ref } from 'vue';
import { messageApi } from '@/api';
import { setBadge } from '@/lib/push';
import { useRealtime, type ConversationChange } from './useRealtime';
import { useSession } from './useSession';

/** Contador de conversas não lidas e de solicitações, compartilhado pelo menu e pela caixa. */
const counts = ref({ conversations: 0, requests: 0 });
let watchers = 0;
let timer: number | undefined;
let stopListening: (() => void) | undefined;

async function refresh() {
  try {
    counts.value = await messageApi.unread();
    setBadge(counts.value.conversations);
  } catch {
    // Sem rede ou sessão expirada: mantém o último valor; o próximo ciclo tenta de novo.
  }
}

function onVisible() {
  if (document.visibilityState === 'visible') void refresh();
}

function onChange(change: ConversationChange) {
  // O "Visto" da outra pessoa não muda o que eu tenho para ler.
  if (change.kind === 'read' && change.actor_id !== useSession().user.value?.id) return;
  void refresh();
}

/**
 * Com `poll`, atualiza com os avisos do tempo real, a cada 30 segundos (reserva) e quando a aba
 * volta ao foco (um intervalo só).
 */
export function useMessages(options: { poll?: boolean } = {}) {
  if (options.poll) {
    if (watchers++ === 0) {
      void refresh();
      timer = window.setInterval(refresh, 30_000);
      document.addEventListener('visibilitychange', onVisible);
      stopListening = useRealtime().onConversationChange(onChange);
    }
    onScopeDispose(() => {
      if (--watchers > 0) return;
      window.clearInterval(timer);
      document.removeEventListener('visibilitychange', onVisible);
      stopListening?.();
    });
  }
  const total = computed(() => counts.value.conversations + counts.value.requests);

  return { counts, total, refresh };
}
