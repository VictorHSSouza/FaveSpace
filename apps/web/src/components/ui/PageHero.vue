<script setup lang="ts">
import type { RouteLocationRaw } from 'vue-router';
import MascotImage, { type Mascot } from './MascotImage.vue';

defineProps<{
  eyebrow: string;
  title: string;
  subtitle?: string;
  /** Link de voltar acima do título (o perfil de quem é a página, a biblioteca…). */
  back?: { label: string; to: RouteLocationRaw };
  /** Mascote ao lado do título. */
  mascot?: Mascot;
}>();
</script>

<!-- Cabeçalho das páginas internas (Biblioteca, Explorar, Tiers). -->
<template>
  <div class="flex flex-wrap items-center justify-between gap-x-8 gap-y-5 pb-6 md:pb-8">
    <MascotImage v-if="mascot" :name="mascot" class="-me-4 size-18 md:-me-3 md:size-28" />
    <div
      class="flex min-w-0 flex-1 flex-col gap-2 font-bold"
      :class="mascot ? 'basis-48' : 'basis-64'"
    >
      <p v-if="back" class="pb-3 text-sm font-normal">
        <RouterLink :to="back.to" class="tap inline-block text-muted hover:text-accent">
          ← {{ back.label }}
        </RouterLink>
      </p>
      <p class="text-xs tracking-widest text-accent uppercase">{{ eyebrow }}</p>
      <h1 class="text-2xl text-ink-strong md:text-3xl">{{ title }}</h1>
      <p v-if="subtitle" class="text-sm font-normal text-muted">{{ subtitle }}</p>
    </div>
    <div v-if="$slots.actions" class="flex flex-wrap items-center gap-2">
      <slot name="actions" />
    </div>
  </div>
</template>
