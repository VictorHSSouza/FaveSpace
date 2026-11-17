<script setup lang="ts">
import { computed, nextTick, ref } from 'vue';
import { useQuery } from '@tanstack/vue-query';
import { useRoute, useRouter } from 'vue-router';
import { Plus, Pencil, ArrowDownWideNarrow } from 'lucide-vue-next';
import type { ListEntry } from '../../types/api';
import { page } from '../../lib/http';
import AsyncState from '../../components/ui/AsyncState.vue';
import PaginationBar from '../../components/ui/PaginationBar.vue';
import ConfirmDialog from '../../components/ui/ConfirmDialog.vue';
import ListEditor from './ListEditor.vue';
import LibraryWork from './LibraryWork.vue';
import LibraryStatus from './LibraryStatus.vue';
import LibraryProgress from './LibraryProgress.vue';
import LibraryScore from './LibraryScore.vue';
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
async function closeEditor() {
  const id = selected.value?.id;
  selected.value = undefined;
  await nextTick();
  if (id == null) return;
  const buttons = document.querySelectorAll<HTMLButtonElement>(`[data-edit-list="${id}"]`);
  Array.from(buttons)
    .find((button) => button.getClientRects().length > 0)
    ?.focus();
}
function openDetails(event: MouseEvent, entry: ListEntry) {
  if (event.defaultPrevented || ![0, 1].includes(event.button) || event.altKey || event.shiftKey)
    return;
  const target = event.target;
  if (
    target instanceof Element &&
    target.closest('a, button, input, select, textarea, label, [contenteditable], [role="button"]')
  )
    return;
  if (window.getSelection()?.isCollapsed === false) return;
  const to = `/listas/${entry.id}`;
  if (event.button === 1 || event.ctrlKey || event.metaKey) {
    event.preventDefault();
    window.open(router.resolve(to).href, '_blank', 'noopener');
  } else {
    void router.push(to);
  }
}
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
      <table class="hidden w-full table-fixed border-collapse text-left @[661px]/library:table">
        <caption class="sr-only">
          Franquias da minha lista
        </caption>
        <colgroup>
          <col class="w-10" />
          <col />
          <col class="w-32" />
          <col class="w-28" />
          <col class="w-24" />
          <col class="w-12" />
        </colgroup>
        <thead>
          <tr class="border-b border-line text-[11px] text-muted">
            <th scope="col" class="px-2.5 pt-4 pb-3 font-medium">
              <span aria-hidden="true">#</span><span class="sr-only">Posição</span>
            </th>
            <th scope="col" class="px-2.5 pt-4 pb-3 font-medium">Obra</th>
            <th scope="col" class="px-2.5 pt-4 pb-3 font-medium">Status</th>
            <th scope="col" class="px-2.5 pt-4 pb-3 font-medium">Progresso</th>
            <th scope="col" class="px-2.5 pt-4 pb-3 font-medium">Nota</th>
            <th scope="col" class="px-2.5 pt-4 pb-3 font-medium">
              <span class="sr-only">Ações</span>
            </th>
          </tr>
        </thead>
        <tbody>
          <tr
            v-for="{ entry, position, currentReview, total, percent } in rows"
            :key="entry.id"
            class="library-row group cursor-pointer border-b border-line hover:bg-subtle focus-within:bg-subtle"
            @click="openDetails($event, entry)"
            @auxclick="openDetails($event, entry)"
          >
            <td class="px-2.5 py-[17px] align-middle text-[11px] text-muted tabular-nums">
              {{ String(position).padStart(2, '0') }}
            </td>
            <th scope="row" class="px-2.5 py-[17px] align-middle font-normal">
              <LibraryWork :entry="entry" :current-review="currentReview" />
            </th>
            <td class="px-2.5 py-[17px] align-middle">
              <LibraryStatus :status="entry.status?.status" />
            </td>
            <td class="px-2.5 py-[17px] align-middle">
              <LibraryProgress
                :title="entry.franchise.title"
                :progress="entry.progress"
                :total="total"
                :percent="percent"
              />
            </td>
            <td class="px-2.5 py-[17px] align-middle"><LibraryScore :value="entry.score" /></td>
            <td class="px-2.5 py-[17px] align-middle">
              <button
                class="inline-flex min-h-[34px] min-w-[34px] items-center justify-center rounded-lg border border-transparent bg-transparent p-[7px] text-muted hover:border-line hover:bg-paper hover:text-ink"
                :aria-label="`Editar ${entry.franchise.title}`"
                :data-edit-list="entry.id"
                :title="`Editar ${entry.franchise.title}`"
                @click="selected = entry"
              >
                <Pencil class="size-4" />
              </button>
            </td>
          </tr>
        </tbody>
      </table>
      <ol
        class="m-0 list-none p-0 @[661px]/library:hidden"
        :start="rows[0]?.position"
        aria-label="Franquias da minha lista"
      >
        <li
          v-for="{ entry, currentReview, total, percent } in rows"
          :key="entry.id"
          class="library-row group relative isolate grid min-h-28 grid-cols-[minmax(0,1fr)_66px_34px] items-center gap-x-2.5 gap-y-2 rounded-lg border-b border-line py-[18px] hover:bg-subtle"
        >
          <RouterLink
            class="absolute inset-0 z-10 rounded-lg focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-accent"
            :to="`/listas/${entry.id}`"
            :aria-label="`Ver lista de ${entry.franchise.title}`"
          />
          <LibraryWork
            class="col-start-1 row-start-1"
            :entry="entry"
            :current-review="currentReview"
            mobile
          />
          <LibraryStatus class="col-start-1 row-start-2 ml-[58px]" :status="entry.status?.status" />
          <LibraryProgress
            class="col-span-2 col-start-2 row-start-2 items-end"
            :title="entry.franchise.title"
            :progress="entry.progress"
            :total="total"
            :percent="percent"
          />
          <LibraryScore class="col-start-2 row-start-1" :value="entry.score" />
          <button
            class="relative z-20 col-start-3 row-start-1 inline-flex min-h-[34px] min-w-[34px] items-center justify-center rounded-lg border border-transparent bg-transparent p-[7px] text-muted hover:border-line hover:bg-paper hover:text-ink"
            :aria-label="`Editar ${entry.franchise.title}`"
            :data-edit-list="entry.id"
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
  <ConfirmDialog v-if="selected" title="Atualizar lista" @close="closeEditor"
    ><ListEditor :entry="selected" @cancel="closeEditor" @saved="closeEditor"
  /></ConfirmDialog>
</template>
