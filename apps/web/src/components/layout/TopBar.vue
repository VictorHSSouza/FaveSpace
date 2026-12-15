<script setup lang="ts">
import AppIcon from '@/components/ui/AppIcon.vue';
import IconButton from '@/components/ui/IconButton.vue';
import BrandLogo from './BrandLogo.vue';
import NotificationBell from '@/components/social/NotificationBell.vue';
import { useSidebar } from '@/composables/useSidebar';
import { isDark, toggleTheme } from '@/lib/theme';
import { useSession } from '@/composables/useSession';

const { toggle, mobileOpen } = useSidebar();
const { user } = useSession();
</script>

<template>
  <header
    class="sticky top-0 z-30 flex items-center justify-between gap-4 border-b border-line bg-canvas/90 p-4 pt-[calc(1rem+env(safe-area-inset-top))] backdrop-blur"
  >
    <div class="flex items-center gap-3">
      <IconButton
        icon="menu"
        label="Abrir ou fechar menu"
        aria-controls="menu"
        :aria-expanded="mobileOpen"
        @click="toggle"
      />
      <BrandLogo class="text-xl lg:hidden" />
    </div>
    <div class="flex items-center gap-1">
      <NotificationBell v-if="user" />
      <IconButton
        icon="sun"
        :label="isDark ? 'Usar tema claro' : 'Usar tema escuro'"
        @click="toggleTheme"
      >
        <AppIcon :name="isDark ? 'moon' : 'sun'" />
      </IconButton>
    </div>
  </header>
</template>
