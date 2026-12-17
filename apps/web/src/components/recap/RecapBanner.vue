<script setup lang="ts">
import { bannerYear } from '@/lib/recap';
import AppIcon from '@/components/ui/AppIcon.vue';

/** Anuncia a retrospectiva na Home de 15 de dezembro (do ano) a 15 de janeiro (do ano anterior). */
const year = bannerYear();
</script>

<template>
  <RouterLink
    v-if="year"
    :to="{ name: 'recap', params: { year: String(year) } }"
    class="group flex items-center gap-4 rounded-2xl bg-zinc-950 p-5 text-zinc-50 ring-1 ring-lime-300/30 transition hover:ring-lime-300"
  >
    <span class="grid size-12 shrink-0 place-items-center rounded-xl bg-lime-300 text-zinc-950">
      <AppIcon name="sparkles" class="size-6" />
    </span>
    <span class="flex flex-1 flex-col">
      <span class="text-xs font-bold tracking-[0.2em] text-lime-300">RETROSPECTIVA {{ year }}</span>
      <span class="text-lg font-bold">Seu ano em anime está pronto</span>
      <span class="text-sm text-zinc-400">O que você concluiu, suas notas mais altas e mais.</span>
    </span>
    <AppIcon
      name="chevronRight"
      class="size-5 text-zinc-400 transition-transform group-hover:translate-x-1"
    />
  </RouterLink>
</template>
