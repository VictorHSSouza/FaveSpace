<script setup lang="ts">
import AppIcon from '@/components/ui/AppIcon.vue';
import IconButton from '@/components/ui/IconButton.vue';
import BrandLogo from './BrandLogo.vue';
import { useSidebar } from '@/composables/useSidebar';
import { isDark, toggleTheme } from '@/lib/theme';

const { toggle, mobileOpen } = useSidebar();
</script>

<template>
  <header
    class="sticky top-0 z-30 flex items-center justify-between gap-4 border-b border-line bg-canvas/90 p-4 backdrop-blur"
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
    <IconButton
      icon="sun"
      :label="isDark ? 'Usar tema claro' : 'Usar tema escuro'"
      @click="toggleTheme"
    >
      <AppIcon :name="isDark ? 'moon' : 'sun'" />
    </IconButton>
  </header>
</template>
