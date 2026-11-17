<script setup lang="ts">
import ButtonLink from '../../components/ui/ButtonLink.vue';
import PageHeading from '../../components/ui/PageHeading.vue';
import StatusMessage from '../../components/ui/StatusMessage.vue';
import { libraryRows, libraryTitle } from './library';
import { useListsQuery, useLibraryOptionsQuery } from './queries';
import { useLibraryFilters } from './useLibraryFilters';
import LibraryToolbar from './LibraryToolbar.vue';
import LibrarySort from './LibrarySort.vue';
import { librarySortOptions, libraryStatusOptions } from './filters';
import AppButton from '../../components/ui/AppButton.vue';

import IconButton from '../../components/ui/IconButton.vue';

import { computed, nextTick, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { Plus, Pencil, ChevronRight } from 'lucide-vue-next';
import type { ListEntry } from './types';

import AsyncState from '../../components/ui/AsyncState.vue';
import PaginationBar from '../../components/ui/PaginationBar.vue';
import ConfirmDialog from '../../components/ui/ConfirmDialog.vue';
import ListEditor from './ListEditor.vue';
import LibraryWork from './LibraryWork.vue';
import LibraryStatus from './LibraryStatus.vue';
import LibraryScore from './LibraryScore.vue';
import CoverImage from '../../components/ui/CoverImage.vue';
const route = useRoute(),
  router = useRouter(),
  selected = ref<ListEntry>();
const currentPage = computed(() => Math.max(1, Number(route.query.page) || 1));
const { search, status, sorting, sortLabel, params, active, canClear, submit, clear } =
  useLibraryFilters();
const lists = useListsQuery(currentPage, params);
const libraryOptions = useLibraryOptionsQuery();
const options = computed(() => {
  const choices = libraryStatusOptions(libraryOptions.data.value?.statuses);
  if (status.value && !choices.some((choice) => choice.value === status.value)) {
    choices.unshift({ value: status.value, label: 'Status selecionado indisponível' });
  }
  return choices;
});
const sortOptions = computed(() => librarySortOptions(libraryOptions.data.value?.list_sorts));
const rows = computed(() => libraryRows(lists.data.value?.data ?? [], lists.data.value?.meta));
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
  <PageHeading class="flex-wrap gap-5 px-4 py-6 min-[491px]:px-page min-[491px]:pt-[30px]">
    <div>
      <h1 class="text-[25px] tracking-[-0.8px] min-[491px]:text-[28px]">Minha lista</h1>
      <p class="mt-1.5 text-caption text-muted">Suas franquias, notas e progresso.</p>
    </div>
    <ButtonLink to="/explorar" variant="primary" size="sm" class="px-3.5 py-2.5"
      ><Plus class="size-[17px]" />Adicionar obra</ButtonLink
    >
  </PageHeading>
  <StatusMessage v-if="route.query.editar">
    Escolha uma franquia para atualizar nota, status ou review.
  </StatusMessage>
  <section
    class="@container/library px-4 pb-[22px] min-[491px]:px-page"
    aria-label="Obras da minha lista"
  >
    <LibraryToolbar
      v-model:search="search"
      v-model:status="status"
      :options="options"
      :active="canClear"
      :error="lists.error.value"
      @submit="submit"
      @clear="clear"
    />
    <p v-if="libraryOptions.error.value" class="pb-2 text-xs text-muted" role="status">
      Não foi possível carregar as opções de filtro e ordenação.
      <AppButton type="button" variant="ghost" size="sm" @click="libraryOptions.refetch()"
        >Tentar novamente</AppButton
      >
    </p>
    <div
      class="flex min-h-[70px] flex-wrap items-center justify-between gap-2 border-b border-line pt-3 min-[491px]:gap-4"
    >
      <h2
        class="-mb-px inline-flex self-stretch items-center gap-2 border-b-2 border-accent py-4 text-caption"
      >
        {{ active ? 'Resultados' : 'Todas as obras'
        }}<span
          v-if="lists.data.value"
          class="rounded bg-subtle px-1.5 py-0.5 text-[11px] font-medium text-muted"
          >{{ lists.data.value.meta.total }}</span
        >
      </h2>
      <LibrarySort v-model="sorting" :options="sortOptions" :label="sortLabel" />
    </div>
    <p v-if="active && lists.data.value" class="sr-only" role="status">
      {{ lists.data.value.meta.total }}
      {{ lists.data.value.meta.total === 1 ? 'obra encontrada' : 'obras encontradas' }}.
    </p>
    <StatusMessage v-if="lists.remaining.value">
      Muitas solicitações. Aguarde {{ lists.remaining.value }} segundos para atualizar a lista.
    </StatusMessage>
    <AsyncState
      v-else
      :loading="lists.isPending.value"
      :error="lists.error.value"
      :empty="!lists.data.value?.data.length"
      :empty-title="active ? 'Nenhuma obra encontrada' : 'Sua lista está vazia'"
      @retry="lists.refetch()"
    >
      <template #empty>
        <p v-if="active" class="text-sm text-muted">
          Experimente outro título ou limpe os filtros.
        </p>
        <RouterLink v-else to="/explorar">Explorar catálogo</RouterLink>
      </template>
      <table class="hidden w-full table-fixed border-collapse text-left @[661px]/library:table">
        <caption class="sr-only">
          Franquias da minha lista
        </caption>
        <colgroup>
          <col class="w-10" />
          <col class="w-[76px]" />
          <col />
          <col class="w-32" />
          <col class="w-[88px]" />
          <col class="w-[52px]" />
          <col class="w-20" />
        </colgroup>
        <thead>
          <tr class="border-b border-line text-[11px] text-muted">
            <th scope="col" class="px-2.5 pt-4 pb-3 font-medium">
              <span aria-hidden="true">#</span><span class="sr-only">Posição</span>
            </th>
            <th scope="col" class="px-2.5 pt-4 pb-3 font-medium">
              <span class="sr-only">Capa</span>
            </th>
            <th scope="col" class="px-2.5 pt-4 pb-3 font-medium">Obra</th>
            <th scope="col" class="px-2.5 pt-4 pb-3 font-medium">Status</th>
            <th scope="col" class="px-2.5 pt-4 pb-3 font-medium">Nota</th>
            <th scope="col" class="px-2.5 pt-4 pb-3 font-medium">Tier</th>
            <th scope="col" class="px-2.5 pt-4 pb-3 font-medium">
              <span class="sr-only">Ações</span>
            </th>
          </tr>
        </thead>
        <tbody>
          <tr
            v-for="{ entry, position, currentReview, total } in rows"
            :key="entry.id"
            class="library-row group cursor-pointer border-b border-line hover:bg-subtle focus-within:bg-subtle"
            @click="openDetails($event, entry)"
            @auxclick="openDetails($event, entry)"
          >
            <td class="px-2.5 py-[17px] align-middle text-[11px] text-muted tabular-nums">
              {{ String(position).padStart(2, '0') }}
            </td>
            <td class="px-2.5 py-[17px] align-middle">
              <CoverImage
                class="h-[78px] w-14 rounded-lg"
                :src="entry.franchise.image"
                :title="libraryTitle(entry.franchise)"
              />
            </td>
            <th scope="row" class="px-2.5 py-[17px] align-middle font-normal">
              <LibraryWork
                :entry="entry"
                :current-review="currentReview"
                :total="total"
                :show-cover="false"
              />
            </th>
            <td class="px-2.5 py-[17px] align-middle">
              <LibraryStatus :status="entry.status?.status" />
            </td>
            <td class="px-2.5 py-[17px] align-middle"><LibraryScore :value="entry.score" /></td>
            <td class="px-2.5 py-[17px] align-middle text-sm text-muted">
              <span title="Classificação por tier ainda não disponível"
                >—<span class="sr-only"> Não disponível</span></span
              >
            </td>
            <td class="py-[17px] pr-2.5 align-middle">
              <div class="flex items-center justify-end gap-1">
                <IconButton
                  class="rounded-lg text-muted hover:border-line hover:bg-paper hover:text-ink"
                  :label="`Editar ${libraryTitle(entry.franchise)}`"
                  :data-edit-list="entry.id"
                  :title="`Editar ${libraryTitle(entry.franchise)}`"
                  @click="selected = entry"
                >
                  <Pencil class="size-4" />
                </IconButton>
                <ChevronRight class="size-4 shrink-0 text-muted" aria-hidden="true" />
              </div>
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
          v-for="{ entry, position, currentReview, total } in rows"
          :key="entry.id"
          class="library-row group relative isolate grid min-h-28 grid-cols-[20px_minmax(0,1fr)_64px_44px] items-center gap-x-2 gap-y-3 rounded-lg border-b border-line py-[18px] hover:bg-subtle"
        >
          <RouterLink
            class="absolute inset-0 z-10 rounded-lg focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-accent"
            :to="`/listas/${entry.id}`"
            :aria-label="`Ver lista de ${libraryTitle(entry.franchise)}`"
          />
          <span class="col-start-1 row-start-1 text-[10px] text-muted tabular-nums">
            {{ String(position).padStart(2, '0') }}
          </span>
          <LibraryWork
            class="col-span-2 col-start-2 row-start-1"
            :entry="entry"
            :current-review="currentReview"
            :total="total"
            mobile
          />
          <div
            class="col-span-3 col-start-2 row-start-2 flex min-w-0 flex-wrap items-center gap-x-4 gap-y-2"
          >
            <LibraryStatus :status="entry.status?.status" />
            <LibraryScore :value="entry.score" />
            <span
              class="text-[10px] text-muted"
              title="Classificação por tier ainda não disponível"
            >
              Tier <span aria-hidden="true">—</span><span class="sr-only">não disponível</span>
            </span>
          </div>
          <IconButton
            class="relative z-20 col-start-4 row-start-1 rounded-lg text-muted hover:border-line hover:bg-paper hover:text-ink"
            :label="`Editar ${libraryTitle(entry.franchise)}`"
            :data-edit-list="entry.id"
            :title="`Editar ${libraryTitle(entry.franchise)}`"
            @click="selected = entry"
          >
            <Pencil class="size-4" />
          </IconButton>
        </li>
      </ol>
    </AsyncState>
    <PaginationBar
      :meta="lists.data.value?.meta"
      @change="router.replace({ query: { ...route.query, page: $event } })"
    />
  </section>
  <ConfirmDialog v-if="selected" title="Atualizar lista" @close="closeEditor"
    ><ListEditor :entry="selected" @cancel="closeEditor" @saved="closeEditor"
  /></ConfirmDialog>
</template>
