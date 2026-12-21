import { ref, watch } from 'vue';
import type Echo from 'laravel-echo';
import { http, setSocketId } from '@/lib/http';
import { useSession } from './useSession';

/** Aviso de que uma conversa mudou. Só números: o conteúdo vem sempre da API. */
export interface ConversationChange {
  conversation_id: number;
  kind: 'sent' | 'deleted' | 'hidden' | 'read' | 'accepted';
  actor_id: number;
  message_id: number | null;
}

type Listener = (change: ConversationChange) => void;

/** Com a conexão de pé, as telas consultam a API bem menos; sem ela, voltam ao ritmo normal. */
const connected = ref(false);
const listeners = new Set<Listener>();
let echo: Echo<'reverb'> | undefined;
let generation = 0;
let started = false;

function close() {
  generation++;
  echo?.disconnect();
  echo = undefined;
  connected.value = false;
  setSocketId(undefined);
}

async function open(userId: number, key: string) {
  close();
  const run = generation;
  try {
    // Baixado só depois de entrar: a primeira tela não espera por ele.
    const [{ default: EchoClient }, { default: Pusher }] = await Promise.all([
      import('laravel-echo'),
      import('pusher-js'),
    ]);
    if (run !== generation) return;
    const origin = new URL(import.meta.env.VITE_API_ORIGIN || window.location.origin);
    const secure = origin.protocol === 'https:';
    const port = Number(origin.port) || (secure ? 443 : 80);
    const client = new Pusher(key, {
      cluster: '',
      wsHost: origin.hostname,
      wsPort: port,
      wssPort: port,
      forceTLS: secure,
      enabledTransports: ['ws', 'wss'],
      channelAuthorization: {
        endpoint: '/broadcasting/auth',
        transport: 'ajax',
        // Pelo cliente da API: leva a sessão e renova o CSRF quando preciso.
        customHandler: ({ socketId, channelName }, callback) => {
          http
            .post<{ auth: string }>('/broadcasting/auth', {
              socket_id: socketId,
              channel_name: channelName,
            })
            .then((data) => callback(null, data))
            .catch((error: Error) => callback(error, null));
        },
      },
    });
    echo = new EchoClient({ broadcaster: 'reverb', key, client });
    client.connection.bind('state_change', ({ current }: { current: string }) => {
      if (run !== generation || current === 'connected') return;
      connected.value = false;
      setSocketId(undefined);
    });
    echo
      .private(`user.${userId}`)
      .listen('.conversation.changed', (change: ConversationChange) => {
        if (run === generation) listeners.forEach((listener) => listener(change));
      })
      // Só vale depois de entrar no canal: conectar sem escutar não traz aviso nenhum.
      .subscribed(() => {
        if (run !== generation) return;
        setSocketId(client.connection.socket_id);
        connected.value = true;
      });
  } catch {
    // Sem tempo real, a consulta periódica dá conta.
    if (run === generation) close();
  }
}

/** Mantém a conexão enquanto a pessoa estiver na conta; chame uma vez, no App. */
export function startRealtime() {
  if (started) return;
  started = true;
  const { user } = useSession();
  watch(
    () => [user.value?.id, user.value?.realtime_key, !!user.value?.email_verified_at] as const,
    ([id, key, verified]) => {
      // Sem e-mail confirmado, a API recusa o canal: o site só mostra a tela de confirmação.
      if (id && key && verified) void open(id, key);
      else close();
    },
    { immediate: true },
  );
}

export function useRealtime() {
  return {
    connected,
    /** Devolve a função que para de escutar. */
    onConversationChange(listener: Listener) {
      listeners.add(listener);
      return () => void listeners.delete(listener);
    },
  };
}
