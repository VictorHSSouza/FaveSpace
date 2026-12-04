<script setup lang="ts">
import type { RouteLocationRaw } from 'vue-router';
import CoverImage from '@/components/ui/CoverImage.vue';
import ScoreBadge from '@/components/ui/ScoreBadge.vue';

defineProps<{
  title: string;
  image?: string | null;
  to?: RouteLocationRaw;
  score?: number | null;
  subtitle?: string;
  text?: string;
  /** O texto é uma resenha com spoiler que quem vê não escolheu ler: só o aviso aparece. */
  spoiler?: boolean;
}>();
</script>

<!-- Capa 2:3 com detalhes revelados no hover/foco (sempre visíveis em telas touch). -->
<template>
  <article
    class="group relative aspect-2/3 overflow-hidden rounded-xl border-2 border-line bg-hover"
  >
    <CoverImage
      :src="image"
      :alt="title"
      class="size-full text-3xl transition-transform duration-300 group-hover:scale-105"
    />
    <div
      class="absolute inset-0 flex flex-col justify-end gap-1 bg-linear-to-t from-black via-black/70 to-transparent p-3 text-white transition-opacity duration-300 sm:gap-2 sm:p-4 pointer-fine:opacity-0 pointer-fine:group-focus-within:opacity-100 pointer-fine:group-hover:opacity-100"
    >
      <ScoreBadge v-if="score != null" :score="score" class="text-sm text-brand!" />
      <h3 class="line-clamp-2 text-sm font-bold sm:text-lg">
        <RouterLink v-if="to" :to="to" class="after:absolute after:inset-0 focus:outline-none">
          {{ title }}
        </RouterLink>
        <template v-else>{{ title }}</template>
      </h3>
      <p v-if="subtitle" class="text-xs text-gray-300">{{ subtitle }}</p>
      <p v-if="text && spoiler" class="text-sm text-gray-300 italic max-sm:hidden">
        Resenha com spoiler
      </p>
      <p v-else-if="text" class="line-clamp-4 text-sm text-gray-100 max-sm:hidden">{{ text }}</p>
      <div v-if="$slots.default" class="relative z-10 pt-1"><slot /></div>
    </div>
    <span
      class="pointer-events-none absolute inset-0 rounded-[inherit] ring-brand-strong ring-inset group-focus-within:ring-2"
      aria-hidden="true"
    />
  </article>
</template>
