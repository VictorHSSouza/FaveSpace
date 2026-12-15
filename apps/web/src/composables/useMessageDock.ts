import { ref } from 'vue';

/** Atalho de mensagens no canto: `visible` na página atual e `open` com o painel aberto. */
const visible = ref(false);
const open = ref(false);

/** Estado compartilhado com os avisos, que saem da frente do atalho. */
export function useMessageDock() {
  return { visible, open };
}
