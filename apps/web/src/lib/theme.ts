import { ref } from 'vue';

const KEY = 'favespace.theme';
const media = () => window.matchMedia('(prefers-color-scheme: dark)');

function readSaved(): 'light' | 'dark' | null {
  try {
    const value = localStorage.getItem(KEY);
    return value === 'light' || value === 'dark' ? value : null;
  } catch {
    return null;
  }
}

/** true quando o tema escuro está ativo. O index.html já aplica a classe antes do Vue montar. */
export const isDark = ref(document.documentElement.classList.contains('dark'));

function apply(dark: boolean) {
  isDark.value = dark;
  document.documentElement.classList.toggle('dark', dark);
  // Barra do sistema no celular e no aplicativo instalado.
  document
    .querySelector('meta[name="theme-color"]')
    ?.setAttribute('content', dark ? '#000000' : '#ffffff');
}

export function toggleTheme() {
  const dark = !isDark.value;
  apply(dark);
  try {
    localStorage.setItem(KEY, dark ? 'dark' : 'light');
  } catch {
    /* armazenamento indisponível: o tema vale só nesta sessão */
  }
}

/** Segue o sistema enquanto o usuário não escolher um tema. */
export function initTheme() {
  apply(readSaved() ? readSaved() === 'dark' : media().matches);
  media().addEventListener('change', (event) => {
    if (!readSaved()) apply(event.matches);
  });
}
