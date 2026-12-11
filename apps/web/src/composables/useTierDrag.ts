import { onScopeDispose, ref } from 'vue';

/** Onde o item vai cair: a faixa e o item que ficará logo depois dele (`null`: no fim). */
export interface DropTarget {
  tier: string;
  before: number | null;
}

const HOLD = 250; // Segurar o dedo por este tempo (ms) começa a arrastar; antes, é rolagem.
const EDGE = 90; // Perto do topo ou do fim da tela (px), arrastar com o dedo rola a página.

/**
 * Arrasta itens entre as faixas da tier list, com o mouse (arrastar nativo) ou com o dedo
 * (segurar e arrastar). As faixas levam `data-tier` e os itens, `data-item`.
 */
export function useTierDrag(drop: (id: number, target: DropTarget) => void) {
  const dragging = ref<number | null>(null);
  const target = ref<DropTarget | null>(null);

  function locate(element: Element | null, x: number): DropTarget | null {
    const tier = element?.closest<HTMLElement>('[data-tier]')?.dataset.tier;
    if (!tier) return null;
    const idOf = (node?: Element | null) => Number((node as HTMLElement | null)?.dataset.item) || 0;
    let item: Element | null | undefined = element?.closest('[data-item]');
    if (item) {
      const { left, width } = item.getBoundingClientRect();
      if (x > left + width / 2) item = item.nextElementSibling;
      if (idOf(item) === dragging.value) item = item?.nextElementSibling;
    }
    return { tier, before: idOf(item) || null };
  }

  function finish(commit: boolean) {
    const id = dragging.value;
    const where = target.value;
    dragging.value = null;
    target.value = null;
    if (commit && id !== null && where) drop(id, where);
  }

  // Dedo: o toque que está segurando ou arrastando um item.
  let touch: { x: number; y: number } | null = null;
  let hold: ReturnType<typeof setTimeout> | undefined;
  let scroll: ReturnType<typeof setInterval> | undefined;
  function release() {
    clearTimeout(hold);
    clearInterval(scroll);
    touch = null;
  }
  onScopeDispose(release);

  /** Eventos do contêiner de todas as faixas. */
  const board = {
    dragover(event: DragEvent) {
      if (dragging.value === null) return;
      target.value = locate(event.target as Element, event.clientX);
      if (target.value) event.preventDefault();
    },
    drop(event: DragEvent) {
      event.preventDefault();
      finish(true);
    },
    dragend: () => finish(false),
  };

  /** Eventos de cada item. */
  const item = (id: number) => ({
    dragstart(event: DragEvent) {
      // Segurar o dedo também iniciaria o arrastar nativo do Android.
      if (touch) return event.preventDefault();
      dragging.value = id;
      event.dataTransfer?.setData('text/plain', String(id));
      if (event.dataTransfer) event.dataTransfer.effectAllowed = 'move';
    },
    touchstart(event: TouchEvent) {
      release();
      if (dragging.value !== null) finish(false);
      if (event.touches.length !== 1) return;
      touch = { x: event.touches[0].clientX, y: event.touches[0].clientY };
      hold = setTimeout(() => {
        dragging.value = id;
        navigator.vibrate?.(15);
        scroll = setInterval(() => {
          if (!touch) return;
          if (touch.y < EDGE) window.scrollBy(0, -10);
          else if (touch.y > window.innerHeight - EDGE) window.scrollBy(0, 10);
        }, 16);
      }, HOLD);
    },
    touchmove(event: TouchEvent) {
      if (!touch) return;
      const { clientX: x, clientY: y } = event.touches[0];
      if (dragging.value === null) {
        // Mexeu antes de segurar: a pessoa está rolando a página.
        if (Math.hypot(x - touch.x, y - touch.y) > 8) release();
        return;
      }
      event.preventDefault();
      touch = { x, y };
      target.value = locate(document.elementFromPoint(x, y), x);
    },
    touchend(event: TouchEvent) {
      const dragged = touch && dragging.value !== null;
      release();
      if (!dragged) return;
      if (event.cancelable) event.preventDefault(); // Não abre a página do item.
      finish(true);
    },
    touchcancel() {
      release();
      finish(false);
    },
    contextmenu(event: Event) {
      if (touch) event.preventDefault();
    },
  });

  return { dragging, target, board, item };
}
