<script setup lang="ts">
import type { RouteLocationRaw } from 'vue-router';
import CoverImage from '@/components/ui/CoverImage.vue';
import ScoreBadge from '@/components/ui/ScoreBadge.vue';

defineProps<{
  title: string;
  image?: string | null;
  to?: RouteLocationRaw;
  score?: number | null;
  scoreLabel?: string;
  subtitle?: string;
  text?: string;
}>();
</script>

<!-- Capa 2:3 com detalhes revelados no hover/foco (sempre visíveis em telas touch). -->
<template>
  <article
    :tabindex="to ? undefined : 0"
    class="group relative aspect-2/3 overflow-hidden rounded-xl border-2 border-line bg-hover hover:border-brand motion-safe:transition-[translate,border-color,box-shadow] motion-safe:duration-300 motion-safe:hover:-translate-y-1 motion-safe:hover:shadow-lg"
  >
    <CoverImage
      :src="image"
      :alt="title"
      class="size-full text-3xl motion-safe:transition-[scale] motion-safe:duration-300 motion-safe:group-focus-within:scale-105 motion-safe:group-hover:scale-105"
    />
    <div
      class="absolute inset-0 flex flex-col justify-end gap-1 bg-linear-to-t from-black via-black/70 to-transparent p-3 text-white motion-safe:transition-opacity motion-safe:duration-300 sm:gap-2 sm:p-4 [@media(hover:hover)]:opacity-0 [@media(hover:hover)]:group-focus-within:opacity-100 [@media(hover:hover)]:group-hover:opacity-100"
    >
      <div v-if="score != null" class="flex flex-wrap items-baseline gap-x-2">
        <ScoreBadge :score="score" class="text-sm text-brand!" />
        <span v-if="scoreLabel" class="text-xs text-gray-300">{{ scoreLabel }}</span>
      </div>
      <h3 class="line-clamp-2 text-sm font-bold sm:text-lg">
        <RouterLink v-if="to" :to="to" class="after:absolute after:inset-0 focus:outline-none">
          {{ title }}
        </RouterLink>
        <template v-else>{{ title }}</template>
      </h3>
      <p v-if="subtitle" class="text-xs text-gray-300">{{ subtitle }}</p>
      <p v-if="text" class="line-clamp-4 text-xs text-gray-100 sm:text-sm">{{ text }}</p>
      <div v-if="$slots.default" class="relative z-10 pt-1"><slot /></div>
    </div>
    <span
      class="pointer-events-none absolute inset-0 rounded-[inherit] ring-brand-strong ring-inset group-focus-within:ring-2"
      aria-hidden="true"
    />
  </article>
</template>
