import { reactive } from 'vue';

export type ToastTone = 'success' | 'error' | 'info';

export interface Toast {
  id: number;
  message: string;
  tone: ToastTone;
  action?: { label: string; run: () => void };
}

const DURATION = { success: 4000, info: 5000, error: 7000 } as const;
/** Tempo para "Desfazer" antes de a ação chegar à API. */
export const UNDO_DELAY = 8000;

/** Timer que pode ser pausado: o aviso não some enquanto o mouse ou o foco está nele. */
function pausableTimer(callback: () => void, delay: number) {
  let remaining = delay;
  let startedAt = Date.now();
  let handle: ReturnType<typeof setTimeout> | undefined = setTimeout(callback, delay);
  return {
    pause() {
      if (!handle) return;
      clearTimeout(handle);
      handle = undefined;
      remaining -= Date.now() - startedAt;
    },
    resume() {
      if (handle) return;
      startedAt = Date.now();
      handle = setTimeout(callback, Math.max(0, remaining));
    },
    clear: () => clearTimeout(handle),
  };
}

const toasts = reactive<Toast[]>([]);
const timers = new Map<number, ReturnType<typeof pausableTimer>>();
/** Chamado quando o aviso sai da tela, por tempo ou pelo "x". */
const closeHooks = new Map<number, () => void>();
/** Ações adiadas ("Desfazer") ainda não enviadas, para enviar antes de sair da página. */
const pending = new Map<number, (leaving: boolean) => Promise<void>>();
let nextId = 1;

function dismiss(id: number) {
  timers.get(id)?.clear();
  timers.delete(id);
  const index = toasts.findIndex((toast) => toast.id === id);
  if (index >= 0) toasts.splice(index, 1);
  const hook = closeHooks.get(id);
  closeHooks.delete(id);
  hook?.();
}

function show(
  message: string,
  options: { tone?: ToastTone; action?: Toast['action']; duration?: number } = {},
) {
  const tone = options.tone ?? 'success';
  const id = nextId++;
  toasts.push({ id, message, tone, action: options.action });
  timers.set(
    id,
    pausableTimer(() => dismiss(id), options.duration ?? DURATION[tone]),
  );
  if (toasts.length > 4) dismiss(toasts[0].id);
  return id;
}

/**
 * Mostra o aviso com "Desfazer" e só executa `commit` quando ele sai da tela
 * (pelo tempo ou pelo "x"). Até lá a interface já reflete a mudança; desfazer chama
 * `undo` e nada vai à API.
 */
function undoable(options: {
  message: string;
  commit: (leaving: boolean) => Promise<unknown>;
  undo: () => void;
  onError?: (error: unknown) => void;
  delay?: number;
}) {
  let done = false;
  const finish = async (leaving: boolean) => {
    if (done) return;
    done = true;
    pending.delete(id);
    try {
      await options.commit(leaving);
    } catch (error) {
      options.onError?.(error);
    }
  };
  const id = show(options.message, {
    tone: 'info',
    duration: options.delay ?? UNDO_DELAY,
    action: {
      label: 'Desfazer',
      run: () => {
        if (done) return;
        done = true;
        pending.delete(id);
        dismiss(id);
        options.undo();
      },
    },
  });
  closeHooks.set(id, () => void finish(false));
  pending.set(id, finish);
}

/**
 * Envia na hora tudo o que ainda está aguardando "Desfazer" (ao sair da página ou da conta).
 * O envio usa `keepalive`, então termina mesmo com a aba fechando.
 */
export function flushPending() {
  return Promise.all(
    [...pending].map(([id, finish]) => {
      const sent = finish(true);
      dismiss(id);
      return sent;
    }),
  );
}

if (typeof window !== 'undefined') window.addEventListener('pagehide', () => void flushPending());

/** Avisos rápidos no canto da tela (estado global compartilhado). */
export function useToast() {
  return {
    toasts,
    dismiss,
    pause: (id: number) => timers.get(id)?.pause(),
    resume: (id: number) => timers.get(id)?.resume(),
    success: (message: string, action?: Toast['action']) => show(message, { action }),
    error: (message: string) => show(message, { tone: 'error' }),
    info: (message: string, action?: Toast['action']) => show(message, { tone: 'info', action }),
    undoable,
  };
}
