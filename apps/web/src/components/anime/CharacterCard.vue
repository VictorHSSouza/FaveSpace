<script setup lang="ts">
import type { RouteLocationRaw } from 'vue-router';
import CoverImage from '@/components/ui/CoverImage.vue';
import ScoreBadge from '@/components/ui/ScoreBadge.vue';

defineProps<{
  name: string;
  subtitle?: string | null;
  image?: string | null;
  score?: number | null;
  /** Com `to`, o card inteiro vira link. */
  to?: RouteLocationRaw;
}>();
</script>

<template>
  <article
    class="group relative grid lift grid-cols-[minmax(0,1fr)_auto] items-center gap-4 card px-3 py-2"
  >
    <div class="flex min-w-0 items-center gap-4">
      <CoverImage :src="image" :alt="name" class="h-20 w-12 shrink-0 rounded-sm text-sm" />
      <div class="min-w-0">
        <p class="truncate text-base font-bold">
          <RouterLink
            v-if="to"
            :to="to"
            class="transition-colors group-hover:text-accent after:absolute after:inset-0 focus:outline-none"
          >
            {{ name }}
          </RouterLink>
          <template v-else>{{ name }}</template>
        </p>
        <p v-if="subtitle" class="truncate text-xs text-muted">{{ subtitle }}</p>
      </div>
    </div>
    <ScoreBadge v-if="score != null" :score="score" class="font-bold" />
    <span
      class="pointer-events-none absolute inset-0 rounded-[inherit] ring-brand-strong ring-inset group-focus-within:ring-2"
      aria-hidden="true"
    />
  </article>
</template>
