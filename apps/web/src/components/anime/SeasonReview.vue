<script setup lang="ts">
import { computed, ref, watch } from 'vue';
import { libraryApi } from '@/api';
import type { SeasonEntry } from '@/api/types';
import { useAsync } from '@/composables/useAsync';
import { formatDate } from '@/lib/format';
import { reviewSocial } from '@/lib/library';
import PaginationBar from '@/components/ui/PaginationBar.vue';
import ReviewBlock from '@/components/ui/ReviewBlock.vue';
import SpoilerGuard from '@/components/ui/SpoilerGuard.vue';
import ReviewActions from '@/components/social/ReviewActions.vue';

/**
 * Resenha atual de uma temporada, com curtidas e comentários, e as versões anteriores.
 * `ownerId`: dono da biblioteca (para o aviso de spoiler e as ações).
 */
const props = defineProps<{ season: SeasonEntry; listId: number; ownerId?: number | null }>();

const review = computed(() => props.season.reviews?.find((item) => item.is_current));
const historyPage = ref(1);
const history = useAsync(
  (signal) =>
    libraryApi.seasonReviewHistory(props.listId, props.season.id, historyPage.value, signal),
  { watch: [historyPage] },
);
const pastReviews = computed(() =>
  (history.data.value?.data ?? []).filter((item) => item.id !== review.value?.id),
);
// Depois de salvar, a versão nova muda a lista de anteriores.
watch(
  () => review.value?.id,
  () => void history.reload(),
);
</script>

<template>
  <div v-if="review" class="flex flex-col gap-6">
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
      <h3 class="text-sm text-muted">
        Versões anteriores <span class="tabular-nums">({{ pastReviews.length }})</span>
      </h3>
      <ol class="flex flex-col border-s border-line">
        <li
          v-for="item in pastReviews"
          :key="item.id"
          class="relative flex flex-col gap-2 ps-6 pb-6 last:pb-0"
        >
          <span class="absolute -start-1 top-1.5 size-2 rounded-full bg-line" aria-hidden="true" />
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
</template>
