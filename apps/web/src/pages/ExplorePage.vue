<script setup lang="ts">
import { computed, reactive } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { catalogApi, libraryApi } from '@/api';
import { ApiError, errorMessage } from '@/lib/http';
import { useAsync } from '@/composables/useAsync';
import { useSession } from '@/composables/useSession';
import { useToast } from '@/composables/useToast';
import { useLibraryRemoval } from '@/composables/useLibraryRemoval';
import { plural, workTitle, yearRange } from '@/lib/format';
import PageHero from '@/components/ui/PageHero.vue';
import SearchField from '@/components/ui/SearchField.vue';
import AsyncState from '@/components/ui/AsyncState.vue';
import SkeletonGrid from '@/components/ui/SkeletonGrid.vue';
import PaginationBar from '@/components/ui/PaginationBar.vue';
import BaseButton from '@/components/ui/BaseButton.vue';
import CoverCard from '@/components/anime/CoverCard.vue';
import type { Franchise } from '@/api/types';

const route = useRoute();
const router = useRouter();
const { isVerified } = useSession();
const toast = useToast();

const search = computed(() => (typeof route.query.q === 'string' ? route.query.q : ''));
const page = computed(() => Math.max(1, Number(route.query.page) || 1));
const setQuery = (q: string, nextPage?: number) =>
  router.replace({
    query: { ...(q ? { q } : {}), ...(nextPage && nextPage > 1 ? { page: nextPage } : {}) },
  });

const results = useAsync((signal) => catalogApi.franchises(page.value, search.value, signal), {
  watch: [search, page],
});

/** Estado do botão "Adicionar" por franquia (o que foi adicionado nesta tela). */
const added = reactive(new Map<number, { entryId?: number; pending?: boolean }>());

// O catálogo não diz o que já está na biblioteca, então ela é lida uma vez: franquia → entrada.
const owned = useAsync(
  async (signal) =>
    new Map(
      (await libraryApi.all({ sort: 'title', order: 'asc' }, signal)).map((entry) => [
        entry.franchise_id,
        entry.id,
      ]),
    ),
);
const { hidden } = useLibraryRemoval();

const entryRoute = (franchiseId: number) => {
  const entryId = added.get(franchiseId)?.entryId ?? owned.data.value?.get(franchiseId);
  return entryId && !hidden.has(entryId) ? { name: 'entry', params: { id: entryId } } : undefined;
};

async function add(franchise: Franchise) {
  added.set(franchise.id, { pending: true });
  try {
    const { data } = await libraryApi.add(franchise.id);
    added.set(franchise.id, { entryId: data.id });
    toast.success(`"${workTitle(franchise)}" foi adicionado à sua biblioteca.`, {
      label: 'Avaliar',
      run: () => void router.push({ name: 'entry', params: { id: data.id } }),
    });
  } catch (error) {
    const duplicated =
      error instanceof ApiError && error.status === 422 && !!error.fields.franchise_id;
    added.set(franchise.id, {});
    if (duplicated) toast.info(`"${workTitle(franchise)}" já está na sua biblioteca.`);
    else toast.error(errorMessage(error));
    if (duplicated) void router.push({ name: 'library', query: { q: workTitle(franchise) } });
  }
}

const subtitle = (franchise: Franchise) =>
  [
    yearRange(franchise.year_start, franchise.year_end),
    franchise.seasons_count ? plural(franchise.seasons_count, 'temporada', 'temporadas') : '',
    franchise.genres
      ?.slice(0, 2)
      .map((genre) => genre.name)
      .join(' • '),
  ]
    .filter(Boolean)
    .join(' · ');
</script>

<template>
  <section class="flex flex-col divide-y divide-line page-x py-12 md:py-16">
    <PageHero
      eyebrow="Explorar"
      title="Encontre seu próximo favorito."
      subtitle="Pesquise no catálogo e adicione animes à sua biblioteca."
    />

    <div class="flex flex-col gap-8 py-8">
      <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between sm:gap-8">
        <SearchField
          :model-value="search"
          quiet
          placeholder="Buscar animes por título…"
          class="sm:max-w-sm"
          @update:model-value="setQuery($event)"
        />
        <p
          v-if="results.data.value"
          class="shrink-0 text-sm text-muted tabular-nums"
          aria-live="polite"
        >
          {{ plural(results.data.value.meta.total, 'resultado', 'resultados') }}
        </p>
      </div>

      <AsyncState
        :loading="results.loading.value && !results.data.value"
        :error="results.error.value"
        :empty="!results.data.value?.data.length"
        empty-text="Nenhum anime encontrado."
        @retry="results.reload"
      >
        <template #loading><SkeletonGrid :count="10" /></template>
        <div
          class="cover-grid transition-opacity"
          :class="results.loading.value && 'pointer-events-none opacity-60'"
        >
          <CoverCard
            v-for="franchise in results.data.value?.data"
            :key="franchise.id"
            :title="workTitle(franchise)"
            :image="franchise.image"
            :score="franchise.score_average"
            :subtitle="subtitle(franchise)"
            :text="franchise.synopsis ?? undefined"
            :to="entryRoute(franchise.id)"
          >
            <BaseButton
              v-if="entryRoute(franchise.id)"
              size="sm"
              icon="check"
              :to="entryRoute(franchise.id)"
            >
              Na biblioteca
            </BaseButton>
            <BaseButton
              v-else
              size="sm"
              icon="plus"
              :loading="added.get(franchise.id)?.pending"
              :disabled="!isVerified || owned.loading.value"
              @click="add(franchise)"
            >
              Adicionar
            </BaseButton>
          </CoverCard>
        </div>
      </AsyncState>

      <PaginationBar
        v-if="results.data.value"
        :page="results.data.value.meta.current_page"
        :last-page="results.data.value.meta.last_page"
        @change="setQuery(search, $event)"
      />
    </div>
  </section>
</template>
