import { computed, ref } from 'vue';

/** Evento do Chrome e do Edge quando o site pode ser instalado (fora do padrão, sem tipo no TS). */
interface InstallPromptEvent extends Event {
  prompt(): Promise<{ outcome: 'accepted' | 'dismissed' }>;
}

/**
 * Como instalar neste aparelho:
 * - `installed`: já está aberto como aplicativo;
 * - `prompt`: o navegador oferece a instalação por um botão;
 * - `ios`: só à mão, pelo menu Compartilhar;
 * - `insecure`: endereço sem HTTPS, que nenhum navegador deixa instalar;
 * - `manual`: pelo menu do navegador, se ele tiver a opção.
 */
export type InstallMode = 'installed' | 'prompt' | 'ios' | 'insecure' | 'manual';

const installed = ref(false);
const prompt = ref<InstallPromptEvent | null>(null);

/** iPhone e iPad; o iPad se apresenta como Mac, mas tem tela de toque. */
export const isIos = (agent: string, touchPoints: number) =>
  /iPhone|iPad|iPod/.test(agent) || (agent.includes('Macintosh') && touchPoints > 1);

/** Chamado uma vez ao abrir o site: o evento do navegador pode vir antes de qualquer tela. */
export function initInstall() {
  const standalone = window.matchMedia('(display-mode: standalone)');
  const apple = (navigator as Navigator & { standalone?: boolean }).standalone === true;
  installed.value = standalone.matches || apple;
  standalone.addEventListener('change', (event) => (installed.value = event.matches || apple));
  window.addEventListener('beforeinstallprompt', (event) => {
    // Sem a janela automática do navegador: a instalação parte do botão do site.
    event.preventDefault();
    prompt.value = event as InstallPromptEvent;
  });
  window.addEventListener('appinstalled', () => (prompt.value = null));

  // Sem rede, o service worker mostra a página "Sem conexão" (public/sw.js).
  if ('serviceWorker' in navigator)
    navigator.serviceWorker.register('/sw.js').catch(() => {
      /* navegação privada ou bloqueio: o site funciona igual, só sem essa página */
    });
}

export function useInstall() {
  const mode = computed<InstallMode>(() => {
    if (installed.value) return 'installed';
    if (prompt.value) return 'prompt';
    if (!window.isSecureContext) return 'insecure';
    return isIos(navigator.userAgent, navigator.maxTouchPoints) ? 'ios' : 'manual';
  });

  /** Abre a confirmação do navegador. Cada evento serve uma vez só. */
  async function install() {
    const event = prompt.value;
    if (!event) return false;
    prompt.value = null;
    return (await event.prompt()).outcome === 'accepted';
  }

  return { mode, installed, install };
}
