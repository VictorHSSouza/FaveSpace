<script setup lang="ts">
import { computed } from 'vue';
import type { SeasonEntry } from '@/api/types';
import { completionLabel } from '@/lib/completion';
import { formatScore, plural, workTitle } from '@/lib/format';
import { seasonRoute } from '@/lib/library';
import { animeTypeLabel, hasPremiered, premiereLabel } from '@/lib/seasons';
import CoverImage from '@/components/ui/CoverImage.vue';
import StatusPill from '@/components/ui/StatusPill.vue';
import EntryLink from './EntryLink.vue';

/**
 * Uma temporada, filme ou especial na aba "Temporadas e extras": o registro de quem é dono da
 * biblioteca. O card inteiro leva à página da temporada (resenha, sinopse, versões).
 * `editable`: é a própria biblioteca (mostra "Avaliar"). `userId`: dono, quando não sou eu.
 */
const props = defineProps<{
  season: SeasonEntry;
  listId: number;
  userId?: number;
  editable?: boolean;
  disabled?: boolean;
}>();
const emit = defineEmits<{ edit: [] }>();

const title = computed(() => workTitle(props.season.anime));
const meta = computed(() =>
  [
    animeTypeLabel(props.season.anime.type),
    props.season.anime.season_year ?? '',
    props.season.anime.episodes ? plural(props.season.anime.episodes, 'episódio', 'episódios') : '',
  ]
    .filter(Boolean)
    .join(' · '),
);
const hasReview = computed(() => !!props.season.reviews?.some((item) => item.is_current));
// Antes da estreia não há o que avaliar: mostra a data prevista no lugar do botão.
const premiered = computed(() => hasPremiered(props.season.anime));
const premiere = computed(() => premiereLabel(props.season.anime));
const progress = computed(() => {
  const seen = props.season.progress;
  if (seen == null) return '';
  return props.season.anime.episodes ? `${seen}/${props.season.anime.episodes} ep.` : `${seen} ep.`;
});
const to = computed(() => seasonRoute(props.listId, props.season.id, props.userId));
</script>

<template>
  <li class="relative isolate flex lift items-stretch gap-4 card border">
    <EntryLink :to="to" :title="title" />
    <CoverImage
      :src="season.anime.image"
      :alt="title"
      class="w-16 shrink-0 rounded-s-[10px] sm:w-20"
    />
    <div class="flex min-w-0 flex-1 flex-col justify-center gap-2 py-3">
      <p v-if="meta" class="text-xs text-muted">{{ meta }}</p>
      <h4 class="font-bold text-ink-strong sm:text-lg">{{ title }}</h4>
      <div class="flex flex-wrap items-center gap-x-4 gap-y-1 text-sm">
        <StatusPill v-if="season.status" :status="season.status.status" />
        <span v-if="progress" class="text-muted tabular-nums">{{ progress }}</span>
        <span v-if="season.score != null" class="font-semibold text-accent">
          ★ {{ formatScore(season.score) }}
        </span>
        <span v-if="season.completed_at" class="text-muted">
          {{ completionLabel(season) }}
        </span>
        <span v-if="!premiered" class="text-muted">{{ premiere }}</span>
        <span v-if="hasReview" class="text-muted">Com resenha</span>
      </div>
    </div>
    <div class="flex shrink-0 items-center py-3 pe-3 sm:pe-4">
      <button
        v-if="editable && premiered"
        type="button"
        class="relative z-20 rounded-lg border border-line bg-surface px-3 py-2 text-sm focus-ring transition-colors hover:bg-hover disabled:opacity-50"
        :disabled="disabled"
        :aria-label="`Avaliar ${title}`"
        @click="emit('edit')"
      >
        Avaliar
      </button>
    </div>
  </li>
</template>
