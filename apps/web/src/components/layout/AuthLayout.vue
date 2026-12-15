<script setup lang="ts">
import { isDark, toggleTheme } from '@/lib/theme';
import AppIcon from '@/components/ui/AppIcon.vue';
import IconButton from '@/components/ui/IconButton.vue';
import BrandLogo from './BrandLogo.vue';

defineProps<{ title: string; subtitle: string }>();
</script>

<!-- Moldura das telas sem login (entrar, criar conta, recuperar senha): marca à esquerda no desktop. -->
<template>
  <div class="grid min-h-dvh lg:grid-cols-2">
    <aside
      class="relative hidden flex-col justify-between overflow-hidden border-e border-line surface-gradient p-12 lg:flex"
    >
      <BrandLogo class="w-fit text-3xl" />
      <div class="flex flex-col gap-4 font-bold">
        <p class="text-sm text-accent">✦ seu espaço para favoritos</p>
        <p class="text-6xl text-ink-strong">O que você ama</p>
        <p class="text-6xl text-slate-600 dark:text-gray-500">fala por você.</p>
      </div>
      <p class="max-w-sm text-sm text-muted">
        Monte sua biblioteca de animes, dê notas, crie tiers e escreva resenhas.
      </p>
      <div
        class="absolute -right-24 -bottom-24 size-72 rounded-full bg-brand/30 blur-3xl"
        aria-hidden="true"
      />
    </aside>

    <main class="flex flex-col">
      <header
        class="flex items-center justify-between p-4 pt-[calc(1rem+env(safe-area-inset-top))]"
      >
        <BrandLogo class="text-xl lg:invisible" />
        <IconButton
          icon="sun"
          :label="isDark ? 'Usar tema claro' : 'Usar tema escuro'"
          @click="toggleTheme"
        >
          <AppIcon :name="isDark ? 'moon' : 'sun'" />
        </IconButton>
      </header>

      <div class="flex flex-1 items-center justify-center px-4 py-10 sm:px-8">
        <div class="flex w-full max-w-md animate-fade-in flex-col gap-8">
          <div class="flex flex-col gap-2">
            <h1 class="text-3xl font-bold text-ink-strong">{{ title }}</h1>
            <p class="text-sm text-muted">{{ subtitle }}</p>
          </div>
          <slot />
        </div>
      </div>
    </main>
  </div>
</template>
