<script setup lang="ts">
import { computed, ref } from 'vue';
import { useQuery } from '@tanstack/vue-query';
import { useRoute, useRouter } from 'vue-router';
import { Plus, Pencil, Star, ArrowDownWideNarrow, MessageSquare } from 'lucide-vue-next';
import type { ListEntry } from '../../types/api';
import { page } from '../../lib/http';
import { visibilityLabels, statusLabel, score } from '../../lib/format';
import AsyncState from '../../components/ui/AsyncState.vue';
import CoverImage from '../../components/ui/CoverImage.vue';
import PaginationBar from '../../components/ui/PaginationBar.vue';
import ConfirmDialog from '../../components/ui/ConfirmDialog.vue';
import ListEditor from './ListEditor.vue';
const route = useRoute(),
  router = useRouter(),
  selected = ref<ListEntry>();
const currentPage = computed(() => Math.max(1, Number(route.query.page) || 1));
const lists = useQuery({
  queryKey: ['lists', currentPage],
  queryFn: ({ signal }) => page<ListEntry>('/anime/lists', { page: currentPage.value }, signal),
});
const rows = computed(() =>
  (lists.data.value?.data ?? []).map((entry, index) => {
    const seasons = entry.seasons ?? [];
    const total =
      seasons.length &&
      seasons.every((season) => season.anime.episodes != null && season.anime.episodes > 0)
        ? seasons.reduce((sum, season) => sum + season.anime.episodes!, 0)
        : undefined;
    return {
      entry,
      total,
      position:
        ((lists.data.value?.meta.current_page ?? 1) - 1) * (lists.data.value?.meta.per_page ?? 25) +
        index +
        1,
      currentReview: entry.reviews?.find((review) => review.is_current),
      percent:
        total && entry.progress != null
          ? Math.min(100, Math.max(0, (entry.progress / total) * 100))
          : undefined,
    };
  }),
);
</script>
<template>
  <header
    class="page-heading flex-wrap gap-5 px-4 py-6 min-[491px]:px-[26px] min-[491px]:pt-[30px]"
  >
    <div>
      <h1 class="text-[25px] tracking-[-0.8px] min-[491px]:text-[28px]">Minha lista</h1>
      <p class="mt-1.5 text-[13px] text-muted">Suas franquias, notas e progresso.</p>
    </div>
    <RouterLink
      class="inline-flex items-center justify-center gap-2 rounded-lg bg-action px-3.5 py-2.5 text-xs font-semibold text-on-action"
      to="/explorar"
      ><Plus class="size-[17px]" />Adicionar obra</RouterLink
    >
  </header>
  <p v-if="route.query.editar" class="notice">
    Escolha uma franquia para atualizar nota, status ou review.
  </p>
  <section
    class="@container/library px-4 pb-[22px] min-[491px]:px-[26px]"
    aria-label="Obras da minha lista"
  >
    <div
      class="flex min-h-[70px] flex-wrap items-center justify-between gap-2 border-b border-line pt-3 min-[491px]:gap-4"
    >
      <h2
        class="-mb-px inline-flex self-stretch items-center gap-2 border-b-2 border-accent py-4 text-[13px]"
      >
        Todas as obras<span
          v-if="lists.data.value"
          class="rounded bg-subtle px-1.5 py-0.5 text-[11px] font-medium text-muted"
          >{{ lists.data.value.meta.total }}</span
        >
      </h2>
      <span
        class="inline-flex items-center gap-[7px] text-[10px] text-muted min-[491px]:text-[11px]"
        ><ArrowDownWideNarrow class="size-3.5" />Adicionadas recentemente</span
      >
    </div>
    <AsyncState
      :loading="lists.isPending.value"
      :error="lists.error.value"
      :empty="!lists.data.value?.data.length"
      empty-title="Sua lista está vazia"
      @retry="lists.refetch()"
    >
      <template #empty><RouterLink to="/explorar">Explorar catálogo</RouterLink></template>
      <div
        class="hidden grid-cols-[24px_minmax(180px,1fr)_124px_94px_70px_34px] items-center gap-4 border-b border-line px-2.5 pt-4 pb-3 text-[11px] text-muted @[661px]/library:grid"
        aria-hidden="true"
      >
        <span>#</span><span>Obra</span><span>Status</span><span>Progresso</span><span>Nota</span
        ><span></span>
      </div>
      <ol class="m-0 list-none p-0" :start="rows[0]?.position">
        <li
          v-for="{ entry, position, currentReview, total, percent } in rows"
          :key="entry.id"
          class="library-row group relative isolate grid min-h-28 grid-cols-[minmax(0,1fr)_66px_34px] items-center gap-x-2.5 gap-y-2 rounded-lg border-b border-line py-[18px] hover:bg-subtle @[661px]/library:grid-cols-[24px_minmax(180px,1fr)_124px_94px_70px_34px] @[661px]/library:gap-4 @[661px]/library:px-2.5 @[661px]/library:py-[17px]"
        >
          <RouterLink
            class="absolute inset-0 z-10 rounded-lg focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-accent"
            :to="`/listas/${entry.id}`"
            :aria-label="`Ver lista de ${entry.franchise.title}`"
          />
          <span
            class="hidden text-[11px] text-muted tabular-nums @[661px]/library:block"
            aria-hidden="true"
            >{{ String(position).padStart(2, '0') }}</span
          >
          <div
            class="col-start-1 row-start-1 flex min-w-0 items-center gap-2.5 @[661px]/library:col-start-auto @[661px]/library:row-start-auto @[661px]/library:gap-3.5"
          >
            <CoverImage
              class="h-[68px] w-12 shrink-0 rounded-lg @[661px]/library:h-[78px] @[661px]/library:w-14"
              :src="entry.franchise.image"
              :title="entry.franchise.title"
            />
            <div class="min-w-0">
              <h2
                class="text-sm leading-[1.45] wrap-anywhere group-hover:underline group-hover:underline-offset-4 @[661px]/library:text-[15px]"
              >
                {{ entry.franchise.title
                }}<Star
                  v-if="entry.favorite"
                  class="ml-1.5 inline size-3 fill-current text-accent"
                  aria-label="Destaque pessoal"
                />
              </h2>
              <p
                class="mt-[5px] text-[10px] leading-normal text-muted wrap-anywhere @[661px]/library:text-[11px]"
              >
                <span v-if="entry.seasons?.length"
                  >{{ entry.seasons.length }}
                  {{ entry.seasons.length === 1 ? 'temporada' : 'temporadas'
                  }}<span aria-hidden="true"> · </span></span
                >{{ visibilityLabels[entry.visibility] }}
              </p>
              <RouterLink
                v-if="currentReview"
                class="relative z-20 mt-[5px] inline-flex items-center gap-1 text-[11px] text-muted hover:text-accent"
                :to="`/reviews/franchise/${currentReview.id}`"
                ><MessageSquare class="size-3" />Ver review</RouterLink
              >
            </div>
          </div>
          <span
            class="library-status col-start-1 row-start-2 ml-[58px] w-fit max-w-full rounded-md border px-2 py-[5px] text-[10px] leading-normal @[661px]/library:col-start-auto @[661px]/library:row-start-auto @[661px]/library:ml-0 @[661px]/library:text-[11px]"
            :class="
              ['Watching', 'Completed'].includes(entry.status?.status ?? '')
                ? 'border-accent/25 bg-selected text-accent'
                : 'border-line text-muted'
            "
            >{{ statusLabel(entry.status?.status) }}</span
          >
          <div
            class="col-span-2 col-start-2 row-start-2 flex flex-col items-end gap-[5px] text-[11px] tabular-nums @[661px]/library:col-span-1 @[661px]/library:col-start-auto @[661px]/library:row-start-auto @[661px]/library:items-start @[661px]/library:text-xs"
            :aria-label="`Progresso de ${entry.franchise.title}`"
          >
            <span v-if="entry.progress != null"
              >{{ entry.progress }}<template v-if="total != null"> / {{ total }}</template
              ><small v-else class="text-[10px]"> episódios</small></span
            >
            <span v-else class="text-muted">—<span class="sr-only"> Não informado</span></span>
            <div
              v-if="percent != null"
              class="h-[3px] w-16 overflow-hidden rounded bg-line"
              aria-hidden="true"
            >
              <span class="block h-full bg-accent" :style="{ width: `${percent}%` }" />
            </div>
            <small v-else-if="total != null" class="text-[10px] text-muted"
              >{{ total }} {{ total === 1 ? 'episódio' : 'episódios' }}</small
            >
          </div>
          <div
            class="library-score col-start-2 row-start-1 flex items-center gap-1 whitespace-nowrap text-accent tabular-nums @[661px]/library:col-start-auto @[661px]/library:row-start-auto"
            :aria-label="`Nota pessoal: ${score(entry.score)} de 10`"
          >
            <Star class="size-[13px]" aria-hidden="true" /><strong class="text-sm font-semibold">{{
              score(entry.score)
            }}</strong
            ><small class="text-[10px] text-muted">/ 10</small>
          </div>
          <button
            class="relative z-20 col-start-3 row-start-1 inline-flex min-h-[34px] min-w-[34px] items-center justify-center rounded-lg border border-transparent bg-transparent p-[7px] text-muted hover:border-line hover:bg-paper hover:text-ink @[661px]/library:col-start-auto @[661px]/library:row-start-auto"
            :aria-label="`Editar ${entry.franchise.title}`"
            :title="`Editar ${entry.franchise.title}`"
            @click="selected = entry"
          >
            <Pencil class="size-4" />
          </button>
        </li>
      </ol>
      <PaginationBar
        :meta="lists.data.value?.meta"
        @change="router.replace({ query: { ...route.query, page: $event } })"
      />
    </AsyncState>
  </section>
  <ConfirmDialog v-if="selected" title="Atualizar lista" @close="selected = undefined"
    ><ListEditor :entry="selected" @cancel="selected = undefined" @saved="selected = undefined"
  /></ConfirmDialog>
</template>
