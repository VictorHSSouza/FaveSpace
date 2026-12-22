<script setup lang="ts">
import { isDark, toggleTheme } from '@/lib/theme';
import AppIcon from '@/components/ui/AppIcon.vue';
import IconButton from '@/components/ui/IconButton.vue';
import MascotImage from '@/components/ui/MascotImage.vue';
import BrandLogo from './BrandLogo.vue';

defineProps<{ title: string; subtitle: string }>();
</script>

<!--
  Moldura das telas sem login (entrar, criar conta, recuperar senha): um cartão no meio da tela, com
  a Violet e o Lime espiando por trás, e órbitas e estrelas da marca ao fundo.
-->
<template>
  <div class="relative isolate flex min-h-dvh flex-col overflow-hidden surface-gradient">
    <div class="pointer-events-none absolute inset-0 -z-10" aria-hidden="true">
      <svg
        class="absolute top-1/2 left-1/2 h-[46rem] w-[120rem] max-w-none -translate-x-1/2 -translate-y-1/2 text-brand-strong/30 dark:text-brand/20"
        viewBox="0 0 1200 460"
        fill="none"
      >
        <ellipse
          cx="600"
          cy="230"
          rx="560"
          ry="150"
          transform="rotate(-12 600 230)"
          stroke="currentColor"
          stroke-width="2"
        />
        <ellipse
          cx="600"
          cy="230"
          rx="430"
          ry="205"
          transform="rotate(9 600 230)"
          stroke="currentColor"
          stroke-width="1"
          opacity="0.6"
          class="text-social"
        />
      </svg>
      <span class="sparkle sparkle-social top-[18%] left-[12%] size-10" />
      <span class="sparkle right-[14%] bottom-[16%] size-8" />
      <span class="sparkle top-[12%] right-[24%] hidden size-4 sm:block" />
      <div class="absolute -right-32 -bottom-32 size-96 rounded-full bg-brand/25 blur-3xl" />
    </div>

    <header class="flex justify-end p-4 pt-[calc(1rem+env(safe-area-inset-top))]">
      <IconButton
        icon="sun"
        :label="isDark ? 'Usar tema claro' : 'Usar tema escuro'"
        @click="toggleTheme"
      >
        <AppIcon :name="isDark ? 'moon' : 'sun'" />
      </IconButton>
    </header>

    <main class="flex flex-1 items-center justify-center px-4 pb-12 sm:px-8">
      <div class="relative w-full max-w-md animate-fade-in">
        <!-- Ocupam a altura do topo, então não empurram o formulário; crescem em janela alta. -->
        <MascotImage
          name="violet"
          class="absolute start-12 bottom-full -mb-4 size-21 -rotate-6 [@media(min-height:62rem)]:size-32"
        />
        <MascotImage
          name="lime"
          class="absolute end-12 bottom-full -mb-4 size-21 rotate-6 [@media(min-height:62rem)]:size-32"
        />
        <div
          class="relative flex flex-col gap-7 rounded-3xl border-2 border-line bg-canvas p-6 shadow-2xl shadow-black/10 sm:p-10"
        >
          <div class="flex flex-col items-center gap-5 text-center">
            <BrandLogo class="text-2xl" />
            <div class="flex flex-col gap-2">
              <h1 class="text-2xl font-bold text-ink-strong md:text-3xl">{{ title }}</h1>
              <p class="text-sm text-muted">{{ subtitle }}</p>
            </div>
          </div>
          <slot />
        </div>
      </div>
    </main>
  </div>
</template>

<style scoped>
/* Estrela de quatro pontas, a mesma do "✦" dos títulos. */
.sparkle {
  position: absolute;
  background: var(--color-brand-strong);
  opacity: 0.7;
  clip-path: polygon(50% 0, 61% 39%, 100% 50%, 61% 61%, 50% 100%, 39% 61%, 0 50%, 39% 39%);
}
/* A estrela maior é violeta, como uma das órbitas. */
.sparkle-social {
  background: var(--color-social);
}
</style>
