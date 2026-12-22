<script setup lang="ts">
import { computed, onBeforeUnmount } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { libraryApi } from '@/api';
import type { LibraryQuery, LibrarySort } from '@/api/types';
import { useAsync } from '@/composables/useAsync';
import { useStoredRef } from '@/lib/storage';
import { entryView, isWatchSort } from '@/lib/library';
import { plural, statusLabel } from '@/lib/format';
import PageHero from '@/components/ui/PageHero.vue';
import BaseButton from '@/components/ui/BaseButton.vue';
import SearchField from '@/components/ui/SearchField.vue';
import SegmentedControl from '@/components/ui/SegmentedControl.vue';
import FilterPills from '@/components/ui/FilterPills.vue';
import QuietSelect from '@/components/ui/QuietSelect.vue';
import ActionMenu from '@/components/ui/ActionMenu.vue';
import AsyncState from '@/components/ui/AsyncState.vue';
import PaginationBar from '@/components/ui/PaginationBar.vue';
import LibraryCompactItem from '@/components/anime/LibraryCompactItem.vue';
import LibraryDiaryItem from '@/components/anime/LibraryDiaryItem.vue';
import LibraryRatingItem from '@/components/anime/LibraryRatingItem.vue';
import { useSession } from '@/composables/useSession';
import { useTierDownload } from '@/composables/useTierDownload';
import { useLibraryRemoval } from '@/composables/useLibraryRemoval';
import { useOwner } from '@/composables/useOwner';

/** Sem `id`: a minha biblioteca. Com `id`: a de outra pessoa (só leitura). */
const props = defineProps<{ id?: string }>();
const { ownerId, isMe, name, canView, owner } = useOwner(() => props.id);

type View = 'compact' | 'diary' | 'rating';
const views = [
  { value: 'compact', label: 'Visualização compacta', icon: 'compact' },
  { value: 'diary', label: 'Visualização diário', icon: 'diary' },
  { value: 'rating', label: 'Visualização por avaliações', icon: 'star' },
] as const;
const itemComponents = {
  compact: LibraryCompactItem,
  diary: LibraryDiaryItem,
  rating: LibraryRatingItem,
};
const view = useStoredRef<View>('favespace.library-view', 'compact', (value): value is View =>
  views.some((option) => option.value === value),
);

const sorts: { value: LibrarySort; label: string }[] = [
  { value: 'updated_at', label: 'atualizados recentemente' },
  { value: 'score', label: 'maior nota' },
  { value: 'tier', label: 'tier' },
  { value: 'title', label: 'título' },
  { value: 'created_at', label: 'adicionados recentemente' },
  { value: 'started_at', label: 'data de início' },
  { value: 'completed_at', label: 'data de conclusão' },
];
// Nas datas, a pessoa escolhe a direção: do primeiro assistido (#1) ao mais recente, ou o contrário.
const directions: { value: 'asc' | 'desc'; label: string }[] = [
  { value: 'asc', label: 'mais antigos primeiro' },
  { value: 'desc', label: 'mais recentes primeiro' },
];

// Filtros vivem na URL: dá para recarregar, voltar e compartilhar a busca.
const route = useRoute();
const router = useRouter();
const text = (key: string) =>
  typeof route.query[key] === 'string' ? (route.query[key] as string) : '';
const page = computed(() => Math.max(1, Number(text('page')) || 1));
const search = computed(() => text('q'));
const status = computed(() => text('status'));
const sort = computed<LibrarySort>(() =>
  sorts.some((option) => option.value === text('sort'))
    ? (text('sort') as LibrarySort)
    : 'updated_at',
);
const watchSort = computed(() => isWatchSort(sort.value));
const order = computed<'asc' | 'desc'>(() => {
  if (watchSort.value) return text('order') === 'desc' ? 'desc' : 'asc';
  return sort.value === 'title' || sort.value === 'tier' ? 'asc' : 'desc';
});

function setQuery(patch: Record<string, string | number | undefined>) {
  const merged: Record<string, unknown> = { ...route.query, page: undefined, ...patch };
  const query = Object.fromEntries(
    Object.entries(merged).filter(([, value]) => value !== undefined && value !== ''),
  ) as Record<string, string>;
  void router.replace({ query });
}

const filters = computed<LibraryQuery>(() => ({
  q: search.value || undefined,
  status_id: status.value ? (status.value === 'none' ? 'none' : Number(status.value)) : undefined,
  sort: sort.value,
  order: order.value,
}));

const statuses = useAsync((signal) => libraryApi.statuses(signal));
const statusOptions = computed(() => [
  { value: '', label: 'Todos' },
  ...(statuses.data.value ?? []).map((item) => ({
    value: String(item.id),
    label: statusLabel(item.status),
  })),
  { value: 'none', label: 'Sem status' },
]);
const library = useAsync(
  (signal) =>
    libraryApi.list(page.value, { ...filters.value, view: 'card' }, signal, ownerId.value),
  { watch: [page, filters, ownerId] },
);

const removal = useLibraryRemoval();
onBeforeUnmount(removal.onRemoved(() => void library.reload()));

const entries = computed(() =>
  (library.data.value?.data ?? [])
    .filter((entry) => !removal.hidden.has(entry.id))
    .map((entry) => entryView(entry, { userId: ownerId.value, sort: sort.value })),
);
const meta = computed(() => {
  const value = library.data.value?.meta;
  if (!value) return undefined;
  const hiddenHere = (library.data.value?.data ?? []).filter((entry) =>
    removal.hidden.has(entry.id),
  ).length;
  return { ...value, total: Math.max(0, value.total - hiddenHere) };
});
const offset = computed(() => ((meta.value?.current_page ?? 1) - 1) * (meta.value?.per_page ?? 25));
const hasFilters = computed(() => !!(search.value || status.value));

const { isVerified } = useSession();
const download = useTierDownload();
</script>

<template>
  <section class="flex flex-col divide-y divide-line page-x py-8 md:py-10">
    <PageHero
      v-if="!isMe"
      :eyebrow="`Biblioteca de ${name}`"
      :title="`O que ${name} anda assistindo.`"
      subtitle="Notas, tiers e resenhas que essa pessoa deixou visíveis para você."
      :back="{ label: 'Voltar ao perfil', to: { name: 'profile', params: { id: ownerId } } }"
    >
      <template #actions>
        <BaseButton
          :to="{ name: 'user-tiers', params: { id: ownerId } }"
          icon="tiers"
          variant="outline"
        >
          Ver a tier list
        </BaseButton>
      </template>
    </PageHero>
    <PageHero
      v-else
      eyebrow="Minha biblioteca"
      title="Meu espaço, minhas regras."
      subtitle="Organize seus animes, notas, tiers e resenhas."
    >
      <template #actions>
        <ActionMenu
          bordered
          label="Mais opções da biblioteca"
          :loading="download.pending.value"
          :items="[
            { label: 'Ver minhas estatísticas', icon: 'chart', to: { name: 'stats' } },
            { label: 'Baixar minha tier list', icon: 'download', run: download.run },
          ]"
        />
        <p v-if="download.error.value" class="text-xs text-red-600 dark:text-red-400" role="alert">
          {{ download.error.value }}
        </p>
      </template>
    </PageHero>

    <div class="flex flex-col gap-6 py-8">
      <div class="flex flex-wrap items-center justify-between gap-4">
        <div>
          <h2 class="text-xl font-bold text-ink-strong">
            {{ isMe ? 'Minha coleção' : 'Coleção' }}
          </h2>
          <p class="text-sm text-muted" aria-live="polite">
            {{ meta ? plural(meta.total, 'anime', 'animes') : 'Carregando…' }}
          </p>
        </div>
        <SegmentedControl v-model="view" :options="[...views]" label="Modo de visualização" />
      </div>

      <!-- Filtros discretos: busca de uma linha, ordenação em texto e status em pílulas -->
      <div class="flex flex-col gap-4">
        <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between sm:gap-8">
          <SearchField
            :model-value="search"
            quiet
            placeholder="Buscar na coleção…"
            class="sm:max-w-sm"
            @update:model-value="setQuery({ q: $event })"
          />
          <div class="flex flex-wrap items-center gap-1 self-start sm:self-auto">
            <QuietSelect
              :model-value="sort"
              :options="sorts"
              label="Ordenar por"
              @update:model-value="setQuery({ sort: $event, order: undefined })"
            />
            <QuietSelect
              v-if="watchSort"
              :model-value="order"
              :options="directions"
              label="Ordem"
              @update:model-value="setQuery({ order: $event })"
            />
          </div>
        </div>
        <FilterPills
          :model-value="status"
          :options="statusOptions"
          label="Filtrar por status"
          @update:model-value="setQuery({ status: $event })"
        />
      </div>
    </div>

    <p v-if="owner.data.value && !canView" class="pt-8 text-muted">
      Este perfil é privado. Siga {{ name }} para ver a biblioteca.
    </p>
    <div v-else class="flex flex-col gap-8 pt-2">
      <AsyncState
        :loading="library.loading.value && !library.data.value"
        :error="library.error.value"
        :empty="!entries.length"
        mascot="violet"
        @retry="library.reload"
      >
        <template #empty>
          <template v-if="hasFilters">Nenhum anime corresponde aos filtros.</template>
          <template v-else-if="!isMe">{{ name }} ainda não tem animes visíveis.</template>
          <template v-else>
            Sua biblioteca está vazia.
            <RouterLink to="/explorar" class="font-semibold text-accent hover:underline">
              Adicione seu primeiro anime.
            </RouterLink>
          </template>
        </template>

        <ul
          class="grid grid-cols-1 gap-3 transition-opacity"
          :class="[
            view === 'diary' && 'lg:grid-cols-2',
            library.loading.value && 'pointer-events-none opacity-60',
          ]"
        >
          <component
            :is="itemComponents[view]"
            v-for="(entry, index) in entries"
            :key="entry.id"
            :entry="entry"
            :position="entry.numbered ? offset + index + 1 : undefined"
          >
            <template v-if="isMe" #actions>
              <ActionMenu
                :label="`Opções de ${entry.title}`"
                :items="[
                  { label: 'Ver detalhes', icon: 'eye', to: entry.to },
                  {
                    label: 'Remover da biblioteca',
                    icon: 'trash',
                    danger: true,
                    disabled: !isVerified,
                    run: () => removal.remove(entry.id, entry.title),
                  },
                ]"
              />
            </template>
          </component>
        </ul>
      </AsyncState>

      <PaginationBar
        v-if="meta"
        :page="meta.current_page"
        :last-page="meta.last_page"
        @change="setQuery({ page: $event })"
      />
    </div>
  </section>
</template>
