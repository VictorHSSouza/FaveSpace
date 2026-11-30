<script setup lang="ts">
import type { WorkView } from '../../types/work';
import CoverImage from '../ui/CoverImage.vue';
import { score } from '../../lib/format';
defineProps<{ work: WorkView; label?: string }>();
</script>
<template>
  <header class="flex flex-col items-start gap-8 sm:flex-row">
    <CoverImage
      class="aspect-[2/3] h-auto w-44 shrink-0 rounded-2xl border border-line sm:w-[30%] sm:max-w-60"
      :src="work.image"
      :title="work.title"
      priority
    />
    <div class="min-w-0 flex-1">
      <p class="mb-3 text-xs font-semibold tracking-widest text-accent uppercase">
        {{ label || (work.kind === 'anime' ? 'Anime' : 'Franquia') }}
      </p>
      <h1 class="text-3xl leading-tight font-bold tracking-tight wrap-anywhere lg:text-5xl">
        {{ work.title }}
      </h1>
      <p v-if="work.originalTitle" class="mt-2 text-sm text-muted">{{ work.originalTitle }}</p>
      <p v-if="work.metadata.length" class="mt-5 flex flex-wrap gap-x-3 gap-y-1 text-sm text-muted">
        <span v-for="item in work.metadata" :key="item">{{ item }}</span>
      </p>
      <div v-if="work.genres.length" class="mt-4 flex flex-wrap gap-2">
        <span
          v-for="genre in work.genres"
          :key="genre"
          class="rounded-full border border-line px-3 py-1 text-xs"
          >{{ genre }}</span
        >
      </div>
      <p v-if="work.globalScore != null" class="mt-4 text-sm font-medium text-accent">
        ★ {{ score(work.globalScore) }} / 10 <span class="text-xs text-muted">no catálogo</span>
      </p>
      <div class="mt-6 flex flex-wrap items-center gap-3"><slot /></div>
    </div>
  </header>
</template>
