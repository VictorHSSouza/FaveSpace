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

/** Escolha da pessoa neste aparelho; `system` segue o claro ou escuro do sistema. */
export type Theme = 'light' | 'dark' | 'system';
export const theme = ref<Theme>(readSaved() ?? 'system');

export function setTheme(value: Theme) {
  theme.value = value;
  apply(value === 'system' ? media().matches : value === 'dark');
  try {
    if (value === 'system') localStorage.removeItem(KEY);
    else localStorage.setItem(KEY, value);
  } catch {
    /* armazenamento indisponível: o tema vale só nesta sessão */
  }
}

/** Atalho do topo: troca entre claro e escuro. */
export const toggleTheme = () => setTheme(isDark.value ? 'light' : 'dark');

/** Segue o sistema enquanto a pessoa não escolher um tema. */
export function initTheme() {
  setTheme(theme.value);
  media().addEventListener('change', (event) => {
    if (theme.value === 'system') apply(event.matches);
  });
}

/**
 * Cor da marca neste aparelho: o verde-lima de hoje ou o roxo em avaliação (etapa 7). O index.html
 * aplica `data-palette` antes do Vue montar; as cores ficam em src/styles/app.css.
 */
export type Palette = 'lime' | 'purple';
const PALETTE_KEY = 'favespace.palette';

function readPalette(): Palette {
  try {
    return localStorage.getItem(PALETTE_KEY) === 'purple' ? 'purple' : 'lime';
  } catch {
    return 'lime';
  }
}

export const palette = ref<Palette>(readPalette());

export function setPalette(value: Palette) {
  palette.value = value;
  if (value === 'purple') document.documentElement.dataset.palette = 'purple';
  else delete document.documentElement.dataset.palette;
  try {
    if (value === 'purple') localStorage.setItem(PALETTE_KEY, value);
    else localStorage.removeItem(PALETTE_KEY);
  } catch {
    /* armazenamento indisponível: a cor vale só nesta sessão */
  }
}
