import type { Directive } from 'vue';

const cleanups = new WeakMap<HTMLElement, () => void>();

/**
 * `v-tilt`: inclina o elemento em 3D seguindo o ponteiro (efeito dos cards do jikan.moe).
 * Só com mouse e sem "reduzir movimento"; o elemento precisa de `transition-transform`.
 */
export const vTilt: Directive<HTMLElement, { max?: number } | undefined> = {
  mounted(el, binding) {
    const fine = window.matchMedia?.('(pointer: fine)').matches;
    const reduced = window.matchMedia?.('(prefers-reduced-motion: reduce)').matches;
    if (!fine || reduced) return;
    const max = binding.value?.max ?? 6;
    const move = (event: PointerEvent) => {
      const rect = el.getBoundingClientRect();
      const x = (event.clientX - rect.left) / rect.width - 0.5;
      const y = (event.clientY - rect.top) / rect.height - 0.5;
      el.style.transform = `perspective(1000px) rotateX(${(-y * 2 * max).toFixed(2)}deg) rotateY(${(x * 2 * max).toFixed(2)}deg) scale3d(1.02, 1.02, 1.02)`;
    };
    const leave = () => (el.style.transform = '');
    el.addEventListener('pointermove', move);
    el.addEventListener('pointerleave', leave);
    cleanups.set(el, () => {
      el.removeEventListener('pointermove', move);
      el.removeEventListener('pointerleave', leave);
    });
  },
  unmounted(el) {
    cleanups.get(el)?.();
    cleanups.delete(el);
  },
};
