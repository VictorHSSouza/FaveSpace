<script setup lang="ts">
import type { RouteLocationRaw } from 'vue-router';
import CoverImage from '@/components/ui/CoverImage.vue';
import ScoreBadge from '@/components/ui/ScoreBadge.vue';

defineProps<{
  name: string;
  subtitle?: string | null;
  image?: string | null;
  score?: number | null;
  favorite?: boolean;
  to?: RouteLocationRaw;
}>();
</script>

<!-- Retrato 2:3 do personagem com nome embaixo; vira link quando recebe `to`. -->
<template>
  <article
    class="group relative overflow-hidden rounded-xl border border-line transition-colors duration-300 hover:border-brand-strong"
  >
    <div class="aspect-2/3 overflow-hidden">
      <CoverImage
        :src="image"
        :alt="name"
        class="size-full text-2xl transition-transform duration-300 group-hover:scale-105"
      />
    </div>
    <div class="flex flex-col gap-1 p-3">
      <h3 class="truncate font-bold">
        <RouterLink v-if="to" :to="to" class="after:absolute after:inset-0 focus:outline-none">
          {{ name }}
        </RouterLink>
        <template v-else>{{ name }}</template>
      </h3>
      <div class="flex items-center justify-between gap-2 text-xs">
        <span v-if="subtitle" class="truncate text-muted">{{ subtitle }}</span>
        <span class="ms-auto flex shrink-0 items-center gap-1.5">
          <span
            v-if="favorite"
            role="img"
            aria-label="Favorito"
            class="text-red-600 dark:text-red-500"
            >♥</span
          >
          <ScoreBadge v-if="score != null" :score="score" />
        </span>
      </div>
    </div>
    <span
      class="pointer-events-none absolute inset-0 rounded-[inherit] ring-brand-strong ring-inset group-focus-within:ring-2"
      aria-hidden="true"
    />
  </article>
</template>
