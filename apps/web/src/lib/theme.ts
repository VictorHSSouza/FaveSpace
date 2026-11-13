import { ref } from 'vue';
export type Theme = 'auto' | 'light' | 'dark';
export const theme = ref<Theme>('auto');
export function setTheme(value: Theme) {
  theme.value = value;
  document.documentElement.dataset.theme = value;
  try {
    localStorage.setItem('favespace.appearance', value);
  } catch {
    /* Storage can be disabled. */
  }
}
export function initTheme() {
  try {
    const stored = localStorage.getItem('favespace.appearance');
    if (stored === 'light' || stored === 'dark' || stored === 'auto') theme.value = stored;
  } catch {
    /* Use the system appearance. */
  }
  document.documentElement.dataset.theme = theme.value;
}
