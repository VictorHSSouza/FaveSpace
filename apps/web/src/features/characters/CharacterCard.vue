<script setup lang="ts">
import { RouterLink } from 'vue-router';
import type { Character } from '../catalog/types';
import CoverImage from '../../components/ui/CoverImage.vue';
import { score as formatScore } from '../../lib/format';
defineProps<{ character: Character; score?: number | null; compact?: boolean; linked?: boolean }>();
</script>
<template>
  <component
    :is="linked === false ? 'article' : RouterLink"
    :to="linked === false ? undefined : `/personagens/${character.id}`"
    class="character-card group min-w-0 overflow-hidden rounded-xl border-2 border-line bg-linear-to-br from-subtle to-selected transition-colors duration-300 hover:border-accent focus-visible:border-accent motion-safe:transition-[transform,border-color,box-shadow] motion-safe:hover:-translate-y-1 motion-safe:hover:shadow-lg motion-safe:hover:shadow-accent/10"
    :class="compact ? 'flex items-center gap-4 px-3 py-2' : 'block'"
    ><CoverImage
      :src="character.image"
      :title="character.name"
      class="overflow-hidden rounded-sm [&>img]:motion-safe:transition-transform [&>img]:motion-safe:duration-300 [&>img]:motion-safe:group-hover:scale-105"
      :class="compact ? 'h-20 w-12' : 'aspect-[2/3] h-auto w-full rounded-none'"
    />
    <div class="min-w-0 flex-1" :class="compact ? '' : 'p-4'">
      <h3 class="font-bold wrap-anywhere">{{ character.name }}</h3>
      <p v-if="character.name_kanji" class="mt-1 text-xs text-muted">{{ character.name_kanji }}</p>
    </div>
    <span v-if="score !== undefined" class="shrink-0 pr-2 text-sm font-bold text-accent">{{
      score == null ? 'Sem nota' : `★ ${formatScore(score)}`
    }}</span></component
  >
</template>
