import { onBeforeUnmount, onMounted, ref } from 'vue';
import { isEditable, isKeyboardOpen } from '@/lib/keyboard';

/** Diz se o teclado do celular está aberto, para tirar da frente o que fica fixo embaixo. */
export function useKeyboardOpen() {
  const open = ref(false);
  let width = 0;
  let fullHeight = 0;

  function update() {
    if (window.innerWidth !== width) {
      width = window.innerWidth;
      fullHeight = 0;
    }
    fullHeight = Math.max(fullHeight, window.innerHeight);
    // Com zoom de pinça a parte visível também encolhe; a escala desfaz isso.
    const view = window.visualViewport;
    const visible = view ? view.height * view.scale : window.innerHeight;
    open.value = isKeyboardOpen(isEditable(document.activeElement), fullHeight, visible);
  }

  onMounted(() => {
    update();
    window.addEventListener('resize', update);
    window.visualViewport?.addEventListener('resize', update);
    document.addEventListener('focusin', update);
    document.addEventListener('focusout', update);
  });
  onBeforeUnmount(() => {
    window.removeEventListener('resize', update);
    window.visualViewport?.removeEventListener('resize', update);
    document.removeEventListener('focusin', update);
    document.removeEventListener('focusout', update);
  });

  return open;
}
