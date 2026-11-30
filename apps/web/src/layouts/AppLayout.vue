<script setup lang="ts">
import { computed } from 'vue';
import { Menu, PanelLeftClose, PanelLeftOpen, SunMoon } from 'lucide-vue-next';
import BrandMark from '../components/ui/BrandMark.vue';
import IconButton from '../components/ui/IconButton.vue';
import AppDialog from '../components/ui/AppDialog.vue';
import AccountControls from './AccountControls.vue';
import SiteNavigation from './SiteNavigation.vue';
import SiteFooter from './SiteFooter.vue';
import { useNavigation } from './navigation';
import { currentUser } from '../features/auth/session';
import { sidebarCollapsed } from '../lib/preferences';
import { theme, setTheme } from '../lib/theme';
const { desktop, drawerOpen, trigger, busy, leave } = useNavigation();
const toggleLabel = computed(() =>
  desktop.value
    ? sidebarCollapsed.value
      ? 'Expandir menu lateral'
      : 'Recolher menu lateral'
    : 'Abrir menu',
);
const themeLabel = computed(() =>
  theme.value === 'auto'
    ? 'Tema do sistema'
    : theme.value === 'dark'
      ? 'Tema escuro'
      : 'Tema claro',
);
function toggle(event: MouseEvent) {
  trigger.value = event.currentTarget as HTMLElement;
  if (desktop.value) sidebarCollapsed.value = !sidebarCollapsed.value;
  else drawerOpen.value = true;
}
function cycleTheme() {
  setTheme(theme.value === 'auto' ? 'light' : theme.value === 'light' ? 'dark' : 'auto');
}
</script>
<template>
  <div
    class="site-shell grid min-h-dvh motion-safe:transition-[grid-template-columns] motion-safe:duration-300 motion-safe:ease-in-out lg:grid-cols-[var(--sidebar-width)_minmax(0,1fr)]"
    :style="{ '--sidebar-width': sidebarCollapsed ? '72px' : '250px' }"
  >
    <aside
      class="sidebar sticky top-0 hidden h-dvh flex-col gap-12 overflow-x-hidden overflow-y-auto border-r border-line bg-paper py-8 lg:flex"
      :class="sidebarCollapsed ? 'items-center px-2' : 'px-4'"
    >
      <BrandMark class="mx-auto" :compact="sidebarCollapsed" />
      <SiteNavigation id="desktop-navigation" :compact="sidebarCollapsed" />
      <div class="mt-auto w-full">
        <AccountControls :compact="sidebarCollapsed" :busy="busy" @logout="leave" />
      </div>
    </aside>
    <div class="min-w-0">
      <header
        class="sticky top-0 z-30 flex h-18 items-center justify-between gap-4 border-b border-line bg-paper px-4 sm:px-6"
      >
        <IconButton
          :label="toggleLabel"
          :title="toggleLabel"
          :aria-expanded="desktop ? !sidebarCollapsed : drawerOpen"
          :aria-controls="desktop ? 'desktop-navigation' : 'mobile-navigation'"
          @click="toggle"
          ><Menu v-if="!desktop" class="size-6" /><PanelLeftOpen
            v-else-if="sidebarCollapsed"
            class="size-5" /><PanelLeftClose v-else class="size-5"
        /></IconButton>
        <BrandMark class="lg:hidden" />
        <IconButton :label="themeLabel" :title="themeLabel" @click="cycleTheme"
          ><SunMoon class="size-5"
        /></IconButton>
      </header>
      <div class="mx-auto w-full max-w-[1600px] px-4 pt-8 sm:px-6 lg:px-16 lg:pt-16 xl:px-16">
        <p
          v-if="currentUser && !currentUser.email_verified_at"
          class="mb-6 rounded-lg border border-line bg-selected px-4 py-3 text-sm"
        >
          Verifique seu e-mail para publicar e interagir.
          <RouterLink class="font-semibold text-accent" to="/verificar-email"
            >Verificar e-mail</RouterLink
          >
        </p>
        <main id="main" tabindex="-1"><RouterView :key="$route.path" /></main>
        <SiteFooter />
      </div>
    </div>
    <Transition
      enter-active-class="motion-safe:transition-transform motion-safe:duration-300"
      enter-from-class="-translate-x-full"
      enter-to-class="translate-x-0"
      leave-active-class="motion-safe:transition-transform motion-safe:duration-300"
      leave-to-class="-translate-x-full"
    >
      <AppDialog
        v-if="drawerOpen && !desktop"
        title="Navegação"
        placement="left"
        :return-focus="trigger"
        @close="drawerOpen = false"
      >
        <div id="mobile-navigation" class="flex min-h-[calc(100dvh-9rem)] flex-col gap-8">
          <BrandMark /><SiteNavigation @navigate="drawerOpen = false" />
          <div class="mt-auto"><AccountControls :busy="busy" @logout="leave" /></div>
        </div>
      </AppDialog>
    </Transition>
  </div>
</template>
