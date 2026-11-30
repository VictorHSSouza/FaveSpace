<script setup lang="ts">
import { computed, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { List, BookOpen, Star, Download } from 'lucide-vue-next';
import FieldErrors from '../../components/ui/FieldErrors.vue';
import { useTierDownload } from '../tiers/useTierDownload';
import AppButton from '../../components/ui/AppButton.vue';
import StatusMessage from '../../components/ui/StatusMessage.vue';
import AsyncState from '../../components/ui/AsyncState.vue';
import PaginationBar from '../../components/ui/PaginationBar.vue';
import ConfirmDialog from '../../components/ui/ConfirmDialog.vue';
import { libraryView } from '../../lib/preferences';
import { pageNumber } from '../../lib/routeState';
import { useListsQuery, useLibraryOptionsQuery } from './queries';
import { useLibraryFilters } from './useLibraryFilters';
import { libraryRows } from './library';
import { librarySortOptions, libraryStatusOptions } from './filters';
import type { ListEntry } from './types';
import LibraryToolbar from './LibraryToolbar.vue';
import LibrarySort from './LibrarySort.vue';
import LibraryEntryCard from './LibraryEntryCard.vue';
import ListEditor from './ListEditor.vue';
const route = useRoute(),
  router = useRouter();
const currentPage = computed(() => pageNumber(route.query.page));
const { search, status, sorting, sortLabel, params, active, canClear, submit, clear } =
  useLibraryFilters();
const lists = useListsQuery(currentPage, params);
const libraryOptions = useLibraryOptionsQuery();
const options = computed(() => {
  const choices = libraryStatusOptions(libraryOptions.data.value?.statuses);
  if (status.value && !choices.some((choice) => choice.value === status.value))
    choices.unshift({ value: status.value, label: 'Status selecionado indisponível' });
  return choices;
});
const sortOptions = computed(() => librarySortOptions(libraryOptions.data.value?.list_sorts));
const rows = computed(() => libraryRows(lists.data.value?.data ?? [], lists.data.value?.meta));
const selected = ref<ListEntry>();
const returnFocus = ref<HTMLElement>();
function edit(entry: ListEntry, trigger?: HTMLElement) {
  selected.value = entry;
  returnFocus.value = trigger;
}
const { busy: exportBusy, error: exportError, download } = useTierDownload();
const views = [
  { value: 'compact', label: 'compacta', icon: List },
  { value: 'diary', label: 'diário', icon: BookOpen },
  { value: 'rating', label: 'por avaliações', icon: Star },
] as const;
</script>
<template>
  <header class="mb-8 flex flex-wrap items-center justify-between gap-6 border-b border-line pb-8">
    <div>
      <p class="mb-3 text-xs font-semibold tracking-widest text-accent uppercase">
        Minha biblioteca
      </p>
      <h1 class="text-3xl font-bold tracking-tight sm:text-4xl lg:text-5xl">
        Meu espaço, minhas regras.
      </h1>
      <p class="mt-3 text-sm text-muted">Organize seus animes, notas, tiers e resenhas.</p>
    </div>
    <div class="flex flex-wrap gap-3">
      <AppButton :disabled="exportBusy" @click="download">
        <Download class="size-4" />
        {{ exportBusy ? 'Preparando download…' : 'Baixar minha TierList' }}
      </AppButton>
      <FieldErrors :error="exportError" />
    </div>
  </header>
  <StatusMessage v-if="route.query.editar"
    >Escolha uma franquia para atualizar nota, status ou review.</StatusMessage
  >
  <section aria-label="Obras da minha lista" class="@container/library">
    <div class="mb-4 flex flex-wrap items-center justify-between gap-4">
      <div>
        <h2 class="text-xl font-semibold">{{ active ? 'Resultados' : 'Minha coleção' }}</h2>
        <p v-if="lists.data.value" class="mt-1 text-xs text-muted">
          {{ lists.data.value.meta.total }}
          {{ lists.data.value.meta.total === 1 ? 'obra' : 'obras' }}
        </p>
      </div>
      <div
        role="group"
        aria-label="Visualização da biblioteca"
        class="flex gap-1 rounded-lg border border-line bg-selected p-1"
      >
        <button
          v-for="view in views"
          :key="view.value"
          type="button"
          :aria-label="`Visualização ${view.label}`"
          :title="`Visualização ${view.label}`"
          :aria-pressed="libraryView === view.value"
          class="grid size-10 place-items-center rounded-md transition-colors pointer-coarse:min-h-touch pointer-coarse:min-w-touch"
          :class="
            libraryView === view.value ? 'bg-action text-on-action' : 'text-muted hover:bg-paper'
          "
          @click="libraryView = view.value"
        >
          <component :is="view.icon" class="size-5" />
        </button>
      </div>
    </div>
    <LibraryToolbar
      v-model:search="search"
      v-model:status="status"
      :options="options"
      :active="canClear"
      :error="lists.error.value"
      @submit="submit"
      @clear="clear"
    />
    <p v-if="libraryOptions.error.value" role="status" class="text-xs text-muted">
      Não foi possível carregar as opções.<AppButton
        type="button"
        variant="ghost"
        size="sm"
        @click="libraryOptions.refetch()"
        >Tentar novamente</AppButton
      >
    </p>
    <div class="my-3 flex justify-end">
      <LibrarySort v-model="sorting" :options="sortOptions" :label="sortLabel" />
    </div>
    <p v-if="active && lists.data.value" class="sr-only" role="status">
      {{ lists.data.value.meta.total }} obras encontradas.
    </p>
    <StatusMessage v-if="lists.remaining.value"
      >Muitas solicitações. Aguarde {{ lists.remaining.value }} segundos para atualizar a
      lista.</StatusMessage
    >
    <AsyncState
      v-else
      :loading="lists.isPending.value"
      :error="lists.error.value"
      :empty="!rows.length"
      :empty-title="active ? 'Nenhuma obra encontrada' : 'Sua lista está vazia'"
      @retry="lists.refetch()"
    >
      <template #empty
        ><p v-if="active">Experimente outro título ou limpe os filtros.</p>
        <p v-else>Suas franquias adicionadas aparecem aqui.</p></template
      >
      <ol
        aria-label="Franquias da minha lista"
        :start="rows[0]?.position"
        :key="libraryView"
        class="m-0 list-none p-0 motion-safe:animate-[panel-in_180ms_ease-out]"
      >
        <LibraryEntryCard
          v-for="row in rows"
          :key="row.entry.id"
          :row="row"
          :mode="libraryView"
          @edit="(trigger) => edit(row.entry, trigger)"
        />
      </ol>
    </AsyncState>
    <PaginationBar
      :meta="lists.data.value?.meta"
      @change="router.replace({ query: { ...route.query, page: $event } })"
    />
  </section>
  <ConfirmDialog
    v-if="selected"
    title="Atualizar lista"
    :return-focus="returnFocus"
    @close="selected = undefined"
    ><ListEditor :entry="selected" @cancel="selected = undefined" @saved="selected = undefined"
  /></ConfirmDialog>
</template>
