import { onScopeDispose, ref } from 'vue';

/** Onde o item vai cair: a faixa e o item que ficará logo depois dele (`null`: no fim). */
export interface DropTarget {
  tier: string;
  before: number | null;
}

const HOLD = 250; // Segurar o dedo por este tempo (ms) começa a arrastar; antes, é rolagem.
const SLACK = 6; // Com o mouse, mexer menos que isto (px) ainda é um clique.
const EDGE = 120; // Perto do topo ou do fim da tela (px), arrastar rola a página…
const SPEED = 1.5; // …e cada vez mais rápido, até esta velocidade (px/ms) na borda.

/** Velocidade da rolagem (px/ms) com o ponteiro na altura `y`: negativa sobe, positiva desce. */
export function edgeSpeed(y: number, height: number) {
  const zone = Math.min(EDGE, height / 4);
  if (y < zone) return -SPEED * Math.min(1, (zone - y) / zone);
  if (y > height - zone) return SPEED * Math.min(1, (y - height + zone) / zone);
  return 0;
}

/**
 * Arrasta itens entre as faixas da tier list, com o mouse ou com o dedo (segurar e arrastar).
 * Não usa o arrastar nativo do navegador, que trava a roda do mouse. As faixas levam `data-tier`
 * e os itens, `data-item`.
 */
export function useTierDrag(drop: (id: number, target: DropTarget) => void) {
  const dragging = ref<number | null>(null);
  const target = ref<DropTarget | null>(null);
  /** Posição do ponteiro na tela, para desenhar o item que está sendo levado. */
  const pointer = ref({ x: 0, y: 0 });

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

  function aim() {
    const { x, y } = pointer.value;
    target.value = locate(document.elementFromPoint(x, y), x);
  }

  // Enquanto arrasta: rola a página perto das bordas e acompanha a rolagem (roda do mouse).
  let frame = 0;
  let last = 0;
  function scroll(now: number) {
    frame = requestAnimationFrame(scroll);
    const speed = edgeSpeed(pointer.value.y, window.innerHeight);
    if (speed) window.scrollBy({ top: speed * Math.min(now - last, 50), behavior: 'instant' });
    last = now;
  }

  function begin(id: number, x: number, y: number) {
    dragging.value = id;
    document.documentElement.classList.add('dragging');
    last = performance.now();
    frame = requestAnimationFrame(scroll);
    window.addEventListener('scroll', aim, { passive: true });
    move(x, y);
  }
  function move(x: number, y: number) {
    pointer.value = { x, y };
    aim();
  }
  function finish(commit: boolean) {
    const id = dragging.value;
    const where = target.value;
    if (id === null) return;
    cancelAnimationFrame(frame);
    window.removeEventListener('scroll', aim);
    document.documentElement.classList.remove('dragging');
    dragging.value = null;
    target.value = null;
    if (commit && where) drop(id, where);
  }

  // Mouse (ou caneta): o botão que está apertado sobre um item.
  let press: { id: number; x: number; y: number; started: boolean } | null = null;
  function onMove(event: PointerEvent) {
    if (!press || event.pointerType === 'touch') return;
    if (!event.buttons) return endPress(false); // Soltou o botão fora da janela.
    const { clientX: x, clientY: y } = event;
    if (!press.started) {
      if (Math.hypot(x - press.x, y - press.y) < SLACK) return;
      press.started = true;
      begin(press.id, x, y);
    } else if (dragging.value !== null) move(x, y);
  }
  function onUp(event: PointerEvent) {
    if (event.pointerType === 'touch') return;
    if (press?.started) {
      // O clique que vem depois de arrastar (ou de cancelar com Esc) não abre a página do item.
      const swallow = (click: Event) => {
        click.preventDefault();
        click.stopPropagation();
      };
      window.addEventListener('click', swallow, { capture: true, once: true });
      setTimeout(() => window.removeEventListener('click', swallow, { capture: true }));
    }
    endPress(true);
  }
  function onKey(event: KeyboardEvent) {
    if (event.key === 'Escape') finish(false);
  }
  const cancelPress = () => endPress(false);
  function endPress(commit: boolean) {
    window.removeEventListener('pointermove', onMove);
    window.removeEventListener('pointerup', onUp);
    window.removeEventListener('pointercancel', cancelPress);
    window.removeEventListener('blur', cancelPress);
    window.removeEventListener('keydown', onKey);
    const started = press?.started;
    press = null;
    if (started) finish(commit);
  }

  // Dedo: se há um toque segurando ou arrastando um item, e onde ele começou.
  let touch: { x: number; y: number } | null = null;
  let hold: ReturnType<typeof setTimeout> | undefined;
  function release() {
    clearTimeout(hold);
    touch = null;
  }
  onScopeDispose(() => {
    release();
    endPress(false);
    finish(false);
  });

  /** Eventos de cada item. */
  const item = (id: number) => ({
    // O arrastar nativo (do link, da imagem ou do Android) cancelaria o nosso.
    dragstart: (event: DragEvent) => event.preventDefault(),
    pointerdown(event: PointerEvent) {
      if (event.pointerType === 'touch' || event.button !== 0) return;
      if ((event.target as Element).closest('button')) return;
      endPress(false);
      press = { id, x: event.clientX, y: event.clientY, started: false };
      window.addEventListener('pointermove', onMove);
      window.addEventListener('pointerup', onUp);
      window.addEventListener('pointercancel', cancelPress);
      window.addEventListener('blur', cancelPress);
      window.addEventListener('keydown', onKey);
    },
    touchstart(event: TouchEvent) {
      release();
      finish(false);
      if (event.touches.length !== 1) return;
      const { clientX: x, clientY: y } = event.touches[0];
      touch = { x, y };
      hold = setTimeout(() => {
        navigator.vibrate?.(15);
        begin(id, x, y);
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
      move(x, y);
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

  return { dragging, target, pointer, item };
}
