<script setup lang="ts">
import { computed } from 'vue';
import type { Anime } from '@/api/types';
import { plural, tenScale, workTitle } from '@/lib/format';
import { animeTypeLabel } from '@/lib/seasons';
import CoverImage from '@/components/ui/CoverImage.vue';
import ScoreBadge from '@/components/ui/ScoreBadge.vue';

/** Uma temporada, filme ou especial na página do catálogo: só os dados do anime. */
const props = defineProps<{ anime: Anime }>();

const title = computed(() => workTitle(props.anime));
const meta = computed(() =>
  [
    animeTypeLabel(props.anime.type),
    props.anime.season_year ?? '',
    props.anime.episodes ? plural(props.anime.episodes, 'episódio', 'episódios') : '',
  ]
    .filter(Boolean)
    .join(' · '),
);
</script>

<template>
  <li class="flex items-stretch gap-4 card border">
    <CoverImage :src="anime.image" :alt="title" class="w-16 shrink-0 rounded-s-[10px] sm:w-20" />
    <div class="flex min-w-0 flex-1 flex-col justify-center gap-2 py-3">
      <p v-if="meta" class="text-xs text-muted">{{ meta }}</p>
      <h3 class="font-bold text-ink-strong sm:text-lg">{{ title }}</h3>
    </div>
    <div v-if="anime.score != null" class="flex shrink-0 items-center pe-4">
      <ScoreBadge :score="tenScale(anime.score)" />
    </div>
  </li>
</template>
