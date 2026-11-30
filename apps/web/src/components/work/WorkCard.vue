<script setup lang="ts">
import { RouterLink } from 'vue-router';
import type { WorkView } from '../../types/work';
import CoverImage from '../ui/CoverImage.vue';
import { score } from '../../lib/format';
defineProps<{ work: WorkView; franchiseOnly?: boolean }>();
const destinations = { anime: 'animes', franchise: 'franquias', list: 'listas' };
</script>
<template>
  <component
    :is="franchiseOnly && work.kind !== 'franchise' ? 'article' : RouterLink"
    :to="
      franchiseOnly && work.kind !== 'franchise'
        ? undefined
        : `/${destinations[work.kind]}/${work.id}`
    "
    :aria-label="`Ver ${work.title}`"
    class="work-card group relative isolate block aspect-[2/3] overflow-hidden rounded-xl border border-line bg-subtle transition-colors duration-300 hover:border-accent focus-visible:outline-2 focus-visible:outline-accent"
  >
    <CoverImage
      class="h-full w-full rounded-none motion-safe:transition-transform motion-safe:duration-300 motion-safe:group-hover:scale-105 motion-safe:group-focus-visible:scale-105"
      :src="work.image"
      :title="work.title"
    />
    <div
      data-work-overlay
      :class="
        franchiseOnly && work.kind !== 'franchise'
          ? 'opacity-100'
          : '[@media(hover:hover)]:opacity-0'
      "
      class="absolute inset-0 flex flex-col justify-end gap-2 bg-linear-to-t from-black/95 via-black/80 to-transparent p-4 text-white opacity-100 transition-opacity duration-300 [@media(hover:hover)]:group-hover:opacity-100 [@media(hover:hover)]:group-focus-visible:opacity-100"
    >
      <span v-if="work.globalScore != null" class="text-sm font-semibold text-lime-300"
        >★ {{ score(work.globalScore) }} <span class="sr-only">nota do catálogo</span></span
      >
      <h2 class="line-clamp-2 text-lg leading-tight font-bold">{{ work.title }}</h2>
      <p v-if="work.genres.length" class="line-clamp-1 text-xs text-slate-300">
        {{ work.genres.join(' · ') }}
      </p>
      <p v-if="work.synopsis" class="line-clamp-3 text-xs text-slate-300">{{ work.synopsis }}</p>
    </div>
  </component>
</template>
