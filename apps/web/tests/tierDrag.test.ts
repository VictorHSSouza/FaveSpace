import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { effectScope, type EffectScope } from 'vue';
import { edgeSpeed, useTierDrag, type DropTarget } from '@/composables/useTierDrag';

let under: Element | null;
let scope: EffectScope;
let drag: ReturnType<typeof useTierDrag>;
const drop = vi.fn<(id: number, target: DropTarget) => void>();
const tier = (key: string) => document.querySelector(`[data-tier="${key}"]`);
const link = () => document.querySelector('[data-item="1"] a')!;

/** Um evento de mouse com as coordenadas, sem depender do PointerEvent do jsdom. */
const mouse = (type: string, x: number, y: number) =>
  Object.assign(
    new MouseEvent(type, { clientX: x, clientY: y, buttons: 1, bubbles: true, cancelable: true }),
    { pointerType: 'mouse' },
  ) as unknown as PointerEvent;
function press() {
  const event = mouse('pointerdown', 100, 100);
  Object.defineProperty(event, 'target', { value: link() });
  drag.item(1).pointerdown(event);
}

beforeEach(() => {
  document.body.innerHTML = `<div data-tier="S"></div><div data-tier="A"><ul><li data-item="1"><a href="#x"></a></li></ul></div>`;
  under = tier('A');
  document.elementFromPoint = () => under;
  drop.mockReset();
  scope = effectScope();
  drag = scope.run(() => useTierDrag(drop))!;
});
afterEach(() => scope.stop());

describe('arrastar na tier list', () => {
  it('um clique não é arraste', () => {
    press();
    window.dispatchEvent(mouse('pointermove', 102, 101));
    window.dispatchEvent(mouse('pointerup', 102, 101));
    expect(drop).not.toHaveBeenCalled();
    expect(link().dispatchEvent(mouse('click', 102, 101))).toBe(true);
  });

  it('solta na faixa embaixo do mouse e não abre o item', () => {
    press();
    window.dispatchEvent(mouse('pointermove', 150, 100));
    expect(drag.dragging.value).toBe(1);
    under = tier('S');
    window.dispatchEvent(mouse('pointermove', 150, 50));
    window.dispatchEvent(mouse('pointerup', 150, 50));
    expect(drop).toHaveBeenCalledExactlyOnceWith(1, { tier: 'S', before: null });
    expect(link().dispatchEvent(mouse('click', 150, 50))).toBe(false);
  });

  it('rolar a página sem mexer o mouse atualiza a faixa', () => {
    press();
    window.dispatchEvent(mouse('pointermove', 150, 100));
    under = tier('S');
    window.dispatchEvent(new Event('scroll'));
    expect(drag.target.value?.tier).toBe('S');
  });

  it('Esc cancela, e soltar depois não move nem abre o item', () => {
    press();
    window.dispatchEvent(mouse('pointermove', 150, 100));
    window.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape' }));
    expect(drag.dragging.value).toBeNull();
    window.dispatchEvent(mouse('pointerup', 150, 100));
    expect(drop).not.toHaveBeenCalled();
    expect(link().dispatchEvent(mouse('click', 150, 100))).toBe(false);
  });

  it('rola mais rápido quanto mais perto da borda', () => {
    expect(edgeSpeed(400, 800)).toBe(0);
    expect(edgeSpeed(0, 800)).toBeLessThan(edgeSpeed(60, 800));
    expect(edgeSpeed(800, 800)).toBeGreaterThan(edgeSpeed(740, 800));
  });
});
