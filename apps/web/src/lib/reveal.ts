import type { Directive } from 'vue';

const observers = new WeakMap<HTMLElement, IntersectionObserver>();

/** Atraso entre um item e o próximo de uma lista, para a entrada em cascata. */
const STEP = 70;

/**
 * Faz o elemento surgir (sobe + fade) quando entra na tela. O valor é a posição na lista,
 * usada para escalonar a entrada: `v-reveal="index"`. Com "reduzir movimento" vira só um fade
 * (ver `.reveal` em app.css).
 */
export const vReveal: Directive<HTMLElement, number | undefined> = {
  mounted(element, { value }) {
    element.classList.add('reveal');
    element.style.setProperty('--reveal-delay', `${Math.min(value ?? 0, 12) * STEP}ms`);
    if (typeof IntersectionObserver === 'undefined') {
      element.classList.add('revealed');
      return;
    }
    const observer = new IntersectionObserver(
      ([entry]) => {
        if (!entry?.isIntersecting) return;
        element.classList.add('revealed');
        observer.disconnect();
      },
      { threshold: 0.15 },
    );
    observer.observe(element);
    observers.set(element, observer);
  },
  unmounted(element) {
    observers.get(element)?.disconnect();
    observers.delete(element);
  },
};
