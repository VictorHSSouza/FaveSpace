import { ref } from 'vue';
import { useStoredRef } from '@/lib/storage';

const collapsed = useStoredRef<boolean>('favespace.sidebar-collapsed', false);
const mobileOpen = ref(false);
const desktop = window.matchMedia('(min-width: 1024px)');

/** Estado do menu lateral: recolhido no desktop, gaveta no mobile. */
export function useSidebar() {
  return {
    collapsed,
    mobileOpen,
    toggle() {
      if (desktop.matches) collapsed.value = !collapsed.value;
      else mobileOpen.value = !mobileOpen.value;
    },
    closeMobile() {
      mobileOpen.value = false;
    },
  };
}
