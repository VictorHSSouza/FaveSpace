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
  <header class="page-heading library-heading">
    <div>
      <h1>Minha lista</h1>
      <p>Suas franquias, notas e progresso.</p>
    </div>
    <RouterLink class="button primary" to="/explorar"><Plus />Adicionar obra</RouterLink>
  </header>
  <p v-if="route.query.editar" class="notice">
    Escolha uma franquia para atualizar nota, status ou review.
  </p>
  <section class="library-content" aria-label="Obras da minha lista">
    <div class="library-toolbar">
      <h2>
        Todas as obras
        <span v-if="lists.data.value" class="library-count">{{ lists.data.value.meta.total }}</span>
      </h2>
      <span class="library-order"><ArrowDownWideNarrow />Adicionadas recentemente</span>
    </div>
    <AsyncState
      :loading="lists.isPending.value"
      :error="lists.error.value"
      :empty="!lists.data.value?.data.length"
      empty-title="Sua lista está vazia"
      @retry="lists.refetch()"
    >
      <template #empty><RouterLink to="/explorar">Explorar catálogo</RouterLink></template>
      <div class="library-columns" aria-hidden="true">
        <span>#</span><span>Obra</span><span>Status</span><span>Progresso</span><span>Nota</span
        ><span></span>
      </div>
      <ol class="library-entries" :start="rows[0]?.position">
        <li
          v-for="{ entry, position, currentReview, total, percent } in rows"
          :key="entry.id"
          class="library-row"
        >
          <span class="library-index" aria-hidden="true">{{
            String(position).padStart(2, '0')
          }}</span>
          <div class="library-work">
            <RouterLink
              class="library-cover"
              :to="`/listas/${entry.id}`"
              :aria-label="`Ver lista de ${entry.franchise.title}`"
              ><CoverImage :src="entry.franchise.image" :title="entry.franchise.title"
            /></RouterLink>
            <div class="library-description">
              <RouterLink :to="`/listas/${entry.id}`"
                ><h2>
                  {{ entry.franchise.title
                  }}<Star
                    v-if="entry.favorite"
                    class="library-highlight"
                    aria-label="Destaque pessoal"
                  /></h2
              ></RouterLink>
              <p class="library-meta">
                <span v-if="entry.seasons?.length"
                  >{{ entry.seasons.length }}
                  {{ entry.seasons.length === 1 ? 'temporada' : 'temporadas'
                  }}<span aria-hidden="true"> · </span></span
                >{{ visibilityLabels[entry.visibility] }}
              </p>
              <RouterLink
                v-if="currentReview"
                class="library-review"
                :to="`/reviews/franchise/${currentReview.id}`"
                ><MessageSquare />Ver review</RouterLink
              >
            </div>
          </div>
          <span class="library-status" :data-status="entry.status?.status">{{
            statusLabel(entry.status?.status)
          }}</span>
          <div class="library-progress" :aria-label="`Progresso de ${entry.franchise.title}`">
            <span v-if="entry.progress != null"
              >{{ entry.progress }}<template v-if="total != null"> / {{ total }}</template
              ><small v-else> episódios</small></span
            >
            <span v-else class="muted">—<span class="sr-only"> Não informado</span></span>
            <div v-if="percent != null" class="library-progress-track" aria-hidden="true">
              <span :style="{ width: `${percent}%` }"></span>
            </div>
            <small v-else-if="total != null" class="muted"
              >{{ total }} {{ total === 1 ? 'episódio' : 'episódios' }}</small
            >
          </div>
          <div class="library-score" :aria-label="`Nota pessoal: ${score(entry.score)} de 10`">
            <Star aria-hidden="true" /><strong>{{ score(entry.score) }}</strong
            ><small>/ 10</small>
          </div>
          <button
            class="library-edit icon-button"
            :aria-label="`Editar ${entry.franchise.title}`"
            :title="`Editar ${entry.franchise.title}`"
            @click="selected = entry"
          >
            <Pencil />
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
<style scoped>
.library-heading {
  padding: 30px 26px 26px;
  flex-wrap: wrap;
  gap: 20px;
}
.library-heading h1 {
  font-size: 28px;
  letter-spacing: -0.8px;
}
.library-heading p {
  font-size: 13px;
  margin-top: 6px;
}
.library-heading .button {
  font-size: 12px;
  padding: 10px 14px;
}
.library-heading .button svg {
  width: 17px;
  height: 17px;
}
.library-content {
  container: library / inline-size;
  padding: 0 26px 22px;
}
.library-toolbar {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 16px;
  border-bottom: 1px solid var(--line);
  min-height: 70px;
  flex-wrap: wrap;
  padding-top: 12px;
}
.library-toolbar h2 {
  display: inline-flex;
  align-items: center;
  gap: 8px;
  font-size: 13px;
  align-self: stretch;
  border-bottom: 2px solid var(--accent);
  margin-bottom: -1px;
  padding: 16px 0;
}
.library-count {
  background: var(--subtle);
  color: var(--muted);
  padding: 2px 7px;
  border-radius: 5px;
  font-size: 11px;
  font-weight: 500;
}
.library-order {
  display: inline-flex;
  align-items: center;
  gap: 7px;
  color: var(--muted);
  font-size: 11px;
}
.library-order svg {
  width: 14px;
  height: 14px;
}
.library-columns,
.library-row {
  display: grid;
  grid-template-columns: 24px minmax(180px, 1fr) 124px 94px 70px 34px;
  gap: 16px;
  align-items: center;
}
.library-columns {
  padding: 16px 10px 12px;
  color: var(--muted);
  font-size: 11px;
  border-bottom: 1px solid var(--line);
}
.library-entries {
  margin: 0;
  padding: 0;
  list-style: none;
}
.library-row {
  padding: 17px 10px;
  border-bottom: 1px solid var(--line);
  min-height: 112px;
  border-radius: 7px;
}
.library-row:hover {
  background: var(--subtle);
}
.library-index {
  color: var(--muted);
  font-size: 11px;
  font-variant-numeric: tabular-nums;
}
.library-work {
  display: flex;
  align-items: center;
  gap: 14px;
  min-width: 0;
}
.library-cover {
  flex-shrink: 0;
}
.library-work :deep(.cover) {
  width: 56px;
  height: 78px;
  border-radius: 7px;
}
.library-description {
  min-width: 0;
}
.library-description h2 {
  font-size: 15px;
  line-height: 1.45;
  overflow-wrap: anywhere;
}
.library-description a:hover h2 {
  text-decoration: underline;
  text-underline-offset: 3px;
}
.library-meta {
  font-size: 11px;
  line-height: 1.5;
  color: var(--muted);
  margin-top: 5px;
  overflow-wrap: anywhere;
}
.library-highlight {
  width: 12px;
  height: 12px;
  margin-left: 6px;
  color: var(--accent);
  fill: currentColor;
  display: inline;
}
.library-review {
  display: inline-flex;
  align-items: center;
  gap: 4px;
  color: var(--muted);
  font-size: 11px;
  margin-top: 5px;
}
.library-review:hover {
  color: var(--accent);
}
.library-review svg {
  width: 12px;
  height: 12px;
}
.library-status {
  font-size: 11px;
  line-height: 1.5;
  color: var(--muted);
  border: 1px solid var(--line);
  border-radius: 6px;
  padding: 5px 8px;
  width: fit-content;
  max-width: 100%;
}
.library-status[data-status='Watching'],
.library-status[data-status='Completed'] {
  color: var(--accent);
  border-color: color-mix(in srgb, var(--accent) 25%, var(--line));
  background: var(--selected);
}
.library-progress {
  display: flex;
  flex-direction: column;
  gap: 5px;
  font-size: 12px;
  font-variant-numeric: tabular-nums;
}
.library-progress small {
  font-size: 10px;
}
.library-progress-track {
  width: 64px;
  height: 3px;
  border-radius: 3px;
  background: var(--line);
  overflow: hidden;
}
.library-progress-track span {
  height: 100%;
  display: block;
  background: var(--accent);
}
.library-score {
  color: var(--accent);
  display: flex;
  align-items: center;
  gap: 4px;
  white-space: nowrap;
  font-variant-numeric: tabular-nums;
}
.library-score strong {
  font-size: 14px;
  font-weight: 650;
}
.library-score svg {
  width: 13px;
  height: 13px;
}
.library-score small {
  font-size: 10px;
  color: var(--muted);
}
.library-edit {
  color: var(--muted);
  border: 1px solid transparent;
  border-radius: 7px;
}
.library-edit:hover {
  color: var(--text);
  border-color: var(--line);
  background: var(--paper);
}
.library-edit svg {
  width: 16px;
  height: 16px;
}
.sr-only {
  position: absolute;
  width: 1px;
  height: 1px;
  padding: 0;
  margin: -1px;
  overflow: hidden;
  clip-path: inset(50%);
  white-space: nowrap;
  border: 0;
}
@container library (max-width: 660px) {
  .library-columns {
    display: none;
  }
  .library-row {
    grid-template-columns: minmax(0, 1fr) 66px 34px;
    gap: 8px 10px;
    padding: 18px 0;
  }
  .library-index {
    display: none;
  }
  .library-work {
    grid-column: 1;
    grid-row: 1;
    gap: 10px;
  }
  .library-work :deep(.cover) {
    width: 48px;
    height: 68px;
  }
  .library-description h2 {
    font-size: 14px;
  }
  .library-meta {
    font-size: 10px;
  }
  .library-score {
    grid-column: 2;
    grid-row: 1;
  }
  .library-edit {
    grid-column: 3;
    grid-row: 1;
  }
  .library-status {
    grid-column: 1;
    grid-row: 2;
    margin-left: 58px;
    font-size: 10px;
  }
  .library-progress {
    grid-column: 2 / 4;
    grid-row: 2;
    align-items: flex-end;
    font-size: 11px;
  }
  .library-progress small {
    font-size: 10px;
  }
}
@media (max-width: 490px) {
  .library-heading {
    padding: 24px 16px;
    gap: 14px;
  }
  .library-heading h1 {
    font-size: 25px;
  }
  .library-content {
    padding-left: 16px;
    padding-right: 16px;
  }
  .library-order {
    font-size: 10px;
    padding-bottom: 12px;
  }
  .library-toolbar {
    gap: 8px;
  }
}
</style>
