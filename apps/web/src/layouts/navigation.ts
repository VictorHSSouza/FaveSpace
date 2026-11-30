import { computed, onScopeDispose, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import {
  Activity,
  Bell,
  Bookmark,
  House,
  ListVideo,
  Layers,
  Search,
  Settings,
  Shield,
  UserRound,
} from 'lucide-vue-next';
import { currentUser, logout } from '../features/auth/session';
import { useAction } from '../lib/action';
import { notify } from '../lib/feedback';
import { message } from '../lib/http';

export const navigationLinks = computed(() => [
  { to: '/inicio', text: 'Início', icon: House },
  { to: '/atividades', text: 'Atividades', icon: Activity },
  { to: '/explorar', text: 'Explorar', icon: Search },
  { to: '/minha-lista', text: 'Minha lista', icon: ListVideo },
  { to: '/personagens', text: 'Personagens', icon: UserRound },
  { to: '/notificacoes', text: 'Notificações', icon: Bell },
  { to: '/favoritos', text: 'Favoritos', icon: Bookmark },
  { to: `/perfil/${currentUser.value?.id}`, text: 'Perfil', icon: UserRound },
  { to: '/tierlist', text: 'TierList', icon: Layers },
  { to: '/configuracoes', text: 'Configurações', icon: Settings },
  ...(currentUser.value?.permissions?.includes('users.manage')
    ? [{ to: '/moderacao', text: 'Moderação', icon: Shield }]
    : []),
]);

export function useNavigation() {
  const route = useRoute();
  const router = useRouter();
  const media =
    typeof window.matchMedia === 'function' ? window.matchMedia('(min-width: 1024px)') : undefined;
  const desktop = ref(media?.matches ?? false);
  const drawerOpen = ref(false);
  const trigger = ref<HTMLElement | null>(null);
  const { busy, run } = useAction();
  const resize = () => {
    desktop.value = media?.matches ?? false;
    drawerOpen.value = false;
  };
  media?.addEventListener('change', resize);
  onScopeDispose(() => media?.removeEventListener('change', resize));
  watch(
    () => route.fullPath,
    () => {
      drawerOpen.value = false;
    },
  );
  async function leave() {
    await run(async () => {
      try {
        await logout();
        await router.replace('/entrar');
      } catch (error) {
        notify(message(error), true);
      }
    });
  }
  return { desktop, drawerOpen, trigger, busy, leave };
}
