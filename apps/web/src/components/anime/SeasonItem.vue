<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { libraryApi } from '@/api';
import type { SeasonEntry } from '@/api/types';
import { useAsync } from '@/composables/useAsync';
import { formatDate, formatScore, plural, workTitle } from '@/lib/format';
import { reviewSocial } from '@/lib/library';
import { animeTypeLabel, hasPremiered, premiereLabel } from '@/lib/seasons';
import CoverImage from '@/components/ui/CoverImage.vue';
import PaginationBar from '@/components/ui/PaginationBar.vue';
import ReviewBlock from '@/components/ui/ReviewBlock.vue';
import SpoilerGuard from '@/components/ui/SpoilerGuard.vue';
import StatusPill from '@/components/ui/StatusPill.vue';
import ReviewActions from '@/components/social/ReviewActions.vue';

/**
 * Uma temporada, filme ou especial dentro da página do anime: o registro de quem é dono da
 * biblioteca e, aberta, a resenha atual com curtidas, comentários e versões anteriores.
 * `editable`: é a própria biblioteca (mostra "Avaliar").
 */
const props = defineProps<{
  season: SeasonEntry;
  listId: number;
  ownerId?: number | null;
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
const review = computed(() => props.season.reviews?.find((item) => item.is_current));
// Antes da estreia não há o que avaliar: mostra a data prevista no lugar do botão.
const premiered = computed(() => hasPremiered(props.season.anime));
const premiere = computed(() => premiereLabel(props.season.anime));
const progress = computed(() => {
  const seen = props.season.progress;
  if (seen == null) return '';
  return props.season.anime.episodes ? `${seen}/${props.season.anime.episodes} ep.` : `${seen} ep.`;
});

// A resenha fica recolhida; as versões anteriores só são buscadas ao abrir.
const open = ref(false);
const historyPage = ref(1);
const history = useAsync(
  (signal) =>
    libraryApi.seasonReviewHistory(props.listId, props.season.id, historyPage.value, signal),
  { watch: [historyPage], immediate: false },
);
const pastReviews = computed(() =>
  (history.data.value?.data ?? []).filter((item) => item.id !== review.value?.id),
);
watch(open, (value) => {
  if (value && !history.data.value) void history.reload();
});
// Depois de salvar, a versão nova muda a lista de anteriores.
watch(
  () => review.value?.id,
  () => {
    if (history.data.value) void history.reload();
  },
);
const panelId = computed(() => `season-review-${props.season.id}`);
</script>

<template>
  <li class="flex flex-col card border">
    <div class="flex items-stretch gap-4">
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
            Terminou em {{ formatDate(season.completed_at) }}
          </span>
          <span v-if="!premiered" class="text-muted">{{ premiere }}</span>
        </div>
      </div>
      <div
        class="flex shrink-0 flex-col items-end justify-center gap-2 py-3 pe-3 sm:flex-row sm:items-center sm:pe-4"
      >
        <button
          v-if="review"
          type="button"
          class="text-sm text-muted underline-offset-4 transition-colors hover:text-ink hover:underline"
          :aria-expanded="open"
          :aria-controls="panelId"
          @click="open = !open"
        >
          {{ open ? 'Ocultar resenha' : 'Ler resenha' }}
        </button>
        <button
          v-if="editable && premiered"
          type="button"
          class="rounded-lg border border-line px-3 py-2 text-sm focus-ring transition-colors hover:bg-hover disabled:opacity-50"
          :disabled="disabled"
          :aria-label="`Avaliar ${title}`"
          @click="emit('edit')"
        >
          Avaliar
        </button>
      </div>
    </div>

    <div v-if="review && open" :id="panelId" class="flex flex-col gap-6 border-t border-line p-5">
      <ReviewBlock
        :text="review.review"
        :spoiler="review.contains_spoilers"
        :owner-id="ownerId"
        :meta="`Escrita em ${formatDate(review.created_at, 'long')}`"
      />
      <ReviewActions
        kind="anime"
        :review-id="review.id"
        :social="reviewSocial(review)"
        :owner-id="ownerId ?? undefined"
      />
      <section v-if="pastReviews.length" class="flex flex-col gap-4">
        <h5 class="text-sm text-muted">
          Versões anteriores <span class="tabular-nums">({{ pastReviews.length }})</span>
        </h5>
        <ol class="flex flex-col border-s border-line">
          <li
            v-for="item in pastReviews"
            :key="item.id"
            class="relative flex flex-col gap-2 ps-6 pb-6 last:pb-0"
          >
            <span
              class="absolute -start-1 top-1.5 size-2 rounded-full bg-line"
              aria-hidden="true"
            />
            <p class="text-xs text-muted">
              Versão {{ item.version_number }} · {{ formatDate(item.created_at, 'long') }}
            </p>
            <SpoilerGuard :spoiler="item.contains_spoilers" :owner-id="ownerId">
              <p class="leading-relaxed whitespace-pre-line text-slate-600 dark:text-gray-400">
                {{ item.review }}
              </p>
            </SpoilerGuard>
          </li>
        </ol>
        <PaginationBar
          v-if="history.data.value && history.data.value.meta.last_page > 1"
          :page="history.data.value.meta.current_page"
          :last-page="history.data.value.meta.last_page"
          @change="historyPage = $event"
        />
      </section>
    </div>
  </li>
</template>
