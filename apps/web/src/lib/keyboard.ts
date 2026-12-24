/** Altura que só o teclado ocupa: barras do navegador que somem ao rolar são bem menores. */
const KEYBOARD_MIN_HEIGHT = 150;

/**
 * Teclado do celular aberto: há um campo em foco e a parte visível encolheu. `fullHeight` é a maior
 * altura já vista nesta largura, porque alguns navegadores encolhem a própria janela.
 */
export function isKeyboardOpen(editing: boolean, fullHeight: number, visibleHeight: number) {
  return editing && fullHeight - visibleHeight > KEYBOARD_MIN_HEIGHT;
}

export function isEditable(element: Element | null) {
  if (!(element instanceof HTMLElement)) return false;
  if (element.isContentEditable || element instanceof HTMLTextAreaElement) return true;
  return (
    element instanceof HTMLInputElement &&
    !['button', 'checkbox', 'color', 'file', 'radio', 'range', 'reset', 'submit'].includes(
      element.type,
    )
  );
}
