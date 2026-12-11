import { shallowRef } from 'vue';

export interface ConfirmOptions {
  title: string;
  message?: string;
  /** Texto do botão que confirma ("Apagar", "Trocar"...). */
  action: string;
  /** Ação que apaga algo: botão vermelho, e o foco começa em "Cancelar". */
  danger?: boolean;
}

/** Pergunta na tela (estado global: só há um `ConfirmDialog`, no App). */
const request = shallowRef<{ options: ConfirmOptions; resolve: (ok: boolean) => void }>();

function answer(ok: boolean) {
  const current = request.value;
  request.value = undefined;
  current?.resolve(ok);
}

/** Pergunta antes de uma ação, no lugar do `window.confirm`: `if (await confirm({ ... }))`. */
function confirm(options: ConfirmOptions) {
  answer(false); // Uma pergunta nova cancela a anterior.
  return new Promise<boolean>((resolve) => (request.value = { options, resolve }));
}

export function useConfirm() {
  return { confirm, request, answer };
}
