<script setup lang="ts">
import { computed } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { catalogApi, characterApi, profileApi } from '@/api';
import { useAsync } from '@/composables/useAsync';
import { plural } from '@/lib/format';
import AppTabs from '@/components/ui/AppTabs.vue';
import AsyncState from '@/components/ui/AsyncState.vue';
import PageHero from '@/components/ui/PageHero.vue';
import PaginationBar from '@/components/ui/PaginationBar.vue';
import SearchField from '@/components/ui/SearchField.vue';
import SectionHeader from '@/components/ui/SectionHeader.vue';
import SkeletonGrid from '@/components/ui/SkeletonGrid.vue';
import FranchiseGrid from '@/components/anime/FranchiseGrid.vue';
import CharacterGrid from '@/components/character/CharacterGrid.vue';
import PeopleList from '@/components/social/PeopleList.vue';
import SuggestedPeople from '@/components/social/SuggestedPeople.vue';
import QuoteRanking from '@/components/quote/QuoteRanking.vue';
import SeasonFriendsCarousel from '@/components/anime/SeasonFriendsCarousel.vue';
import DiscoverSections from '@/components/anime/DiscoverSections.vue';

// Uma busca para tudo, como no Instagram. Sem busca, só destaques (nada de catálogo inteiro
// paginado); buscando, "Tudo" mostra um pouco de cada tipo e as abas, os resultados com páginas.
// Aba, busca e página ficam na URL.
type Tab = 'all' | 'animes' | 'characters' | 'people';
const slugs: Record<Tab, string | undefined> = {
  all: undefined,
  animes: 'animes',
  characters: 'personagens',
  people: 'pessoas',
};
const tabs = [
  { value: 'all' as const, label: 'Tudo' },
  { value: 'animes' as const, label: 'Animes' },
  { value: 'characters' as const, label: 'Personagens' },
  { value: 'people' as const, label: 'Pessoas' },
];
/** Quantos itens de cada tipo aparecem em "Tudo". */
const PREVIEW = { animes: 10, characters: 6, people: 4 };
/** Personagens em destaque (os mais favoritados) na aba Personagens sem busca. */
const HIGHLIGHTS = 12;

const route = useRoute();
const router = useRouter();
const text = (key: string) => (typeof route.query[key] === 'string' ? route.query[key] : '');
const search = computed(() => text('q'));
const page = computed(() => Math.max(1, Number(text('page')) || 1));
const tab = computed<Tab>({
  get: () => (Object.keys(slugs) as Tab[]).find((value) => slugs[value] === text('aba')) ?? 'all',
  set: (value) => setQuery({ aba: slugs[value] }),
});
function setQuery(patch: Record<string, string | number | undefined>) {
  const merged: Record<string, unknown> = { ...route.query, page: undefined, ...patch };
  void router.replace({
    query: Object.fromEntries(
      Object.entries(merged).filter(
        ([, value]) => value !== undefined && value !== '' && value !== 1,
      ),
    ) as Record<string, string>,
  });
}
const tabRoute = (value: Tab) => ({
  query: { ...(search.value ? { q: search.value } : {}), aba: slugs[value] },
});

// Sem busca, só os personagens em destaque são carregados; animes e pessoas vêm das seções.
const wants = (kind: Exclude<Tab, 'all'>) =>
  search.value
    ? tab.value === kind || tab.value === 'all'
    : kind === 'characters' && tab.value === kind;
const pageFor = (kind: Exclude<Tab, 'all'>) =>
  tab.value === kind && search.value ? page.value : 1;

const animes = useAsync(
  (signal) =>
    wants('animes')
      ? catalogApi.franchises(pageFor('animes'), search.value, signal)
      : Promise.resolve(null),
  { watch: [tab, search, page] },
);
const characters = useAsync(
  (signal) =>
    wants('characters')
      ? characterApi.catalog(pageFor('characters'), search.value, signal)
      : Promise.resolve(null),
  { watch: [tab, search, page] },
);
// Pessoas só aparecem buscando (a API exige o termo).
const people = useAsync(
  (signal) =>
    wants('people') && search.value
      ? profileApi.search(search.value, pageFor('people'), signal)
      : Promise.resolve(null),
  { watch: [tab, search, page] },
);

const current = computed(() =>
  tab.value === 'characters' ? characters : tab.value === 'people' ? people : animes,
);
const total = computed(() => current.value.data.value?.meta.total);
const units: Record<Tab, [string, string]> = {
  all: ['resultado', 'resultados'],
  animes: ['anime', 'animes'],
  characters: ['personagem', 'personagens'],
  people: ['pessoa', 'pessoas'],
};
const nothingFound = computed(
  () =>
    tab.value === 'all' &&
    !!search.value &&
    !animes.loading.value &&
    !characters.loading.value &&
    !people.loading.value &&
    !animes.data.value?.data.length &&
    !characters.data.value?.data.length &&
    !people.data.value?.data.length,
);
</script>

<template>
  <section class="flex flex-col divide-y divide-line page-x py-8 md:py-10">
    <PageHero
      eyebrow="Explorar"
      title="Encontre seu próximo favorito."
      subtitle="Pesquise animes, personagens e pessoas para seguir."
    />

    <!-- As abas já têm a própria linha: a do bloco sairia repetida. -->
    <div class="flex flex-col gap-6 border-b-0 pt-8">
      <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between sm:gap-8">
        <SearchField
          :model-value="search"
          quiet
          placeholder="Buscar animes, personagens ou @pessoas…"
          class="sm:max-w-md"
          @update:model-value="setQuery({ q: $event })"
        />
        <p
          v-if="tab !== 'all' && search && total !== undefined"
          class="shrink-0 text-sm text-muted tabular-nums"
          aria-live="polite"
        >
          {{ plural(total, ...units[tab]) }}
        </p>
      </div>
      <AppTabs v-model="tab" :tabs="tabs" />
    </div>

    <div :id="`panel-${tab}`" role="tabpanel" :aria-labelledby="`tab-${tab}`" class="pt-8">
      <!-- Tudo, buscando: um pouco de cada tipo -->
      <div v-if="tab === 'all' && search" class="flex flex-col gap-14">
        <p v-if="nothingFound" class="text-muted">Nada encontrado para “{{ search }}”.</p>

        <section v-if="people.data.value?.data.length" class="flex flex-col gap-4">
          <SectionHeader title="Pessoas" :to="tabRoute('people')" link-label="Ver todas" />
          <PeopleList :people="people.data.value.data.slice(0, PREVIEW.people)" />
        </section>

        <section v-if="animes.data.value?.data.length" class="flex flex-col gap-6">
          <SectionHeader title="Animes" :to="tabRoute('animes')" link-label="Ver todos" />
          <FranchiseGrid :franchises="animes.data.value.data.slice(0, PREVIEW.animes)" />
        </section>

        <section v-if="characters.data.value?.data.length" class="flex flex-col gap-6">
          <SectionHeader title="Personagens" :to="tabRoute('characters')" link-label="Ver todos" />
          <CharacterGrid :characters="characters.data.value.data.slice(0, PREVIEW.characters)" />
        </section>

        <SkeletonGrid
          v-if="!nothingFound && animes.loading.value && !animes.data.value"
          :count="10"
        />
      </div>

      <!-- Sem busca: destaques de cada aba -->
      <div v-else-if="!search" class="flex flex-col gap-8">
        <template v-if="tab === 'all'">
          <DiscoverSections class="border-b border-line pb-10" />
          <SeasonFriendsCarousel class="border-b border-line pb-10" />
          <SuggestedPeople class="border-b border-line pb-10" />
          <QuoteRanking />
        </template>
        <template v-else-if="tab === 'animes'">
          <p class="text-muted">Busque um anime pelo nome ou comece pelos destaques.</p>
          <DiscoverSections />
        </template>
        <template v-else-if="tab === 'characters'">
          <p class="text-muted">Busque um personagem pelo nome ou comece pelos mais favoritados.</p>
          <AsyncState
            :loading="characters.loading.value && !characters.data.value"
            :error="characters.error.value"
            :empty="!characters.data.value?.data.length"
            empty-text="Nenhum personagem em destaque."
            @retry="characters.reload"
          >
            <template #loading><SkeletonGrid :count="HIGHLIGHTS" /></template>
            <section v-if="characters.data.value" class="flex flex-col gap-6">
              <SectionHeader title="Mais favoritados" />
              <CharacterGrid :characters="characters.data.value.data.slice(0, HIGHLIGHTS)" />
            </section>
          </AsyncState>
        </template>
        <template v-else>
          <p class="text-muted">Digite um nome ou @usuário para encontrar pessoas.</p>
          <SuggestedPeople title="Ou comece por aqui" />
        </template>
      </div>

      <!-- Buscando numa aba: resultados com páginas -->
      <div v-else class="flex flex-col gap-8">
        <AsyncState
          :loading="current.loading.value && !current.data.value"
          :error="current.error.value"
          :empty="!current.data.value?.data.length"
          :empty-text="
            tab === 'people'
              ? 'Ninguém encontrado.'
              : tab === 'characters'
                ? 'Nenhum personagem encontrado.'
                : 'Nenhum anime encontrado.'
          "
          @retry="current.reload"
        >
          <template #loading>
            <SkeletonGrid v-if="tab !== 'people'" :count="tab === 'characters' ? 12 : 10" />
          </template>
          <PeopleList
            v-if="tab === 'people' && people.data.value"
            :people="people.data.value.data"
          />
          <CharacterGrid
            v-else-if="tab === 'characters' && characters.data.value"
            :characters="characters.data.value.data"
            :dimmed="characters.loading.value"
          />
          <FranchiseGrid
            v-else-if="animes.data.value"
            :franchises="animes.data.value.data"
            :dimmed="animes.loading.value"
          />
        </AsyncState>

        <PaginationBar
          v-if="current.data.value"
          :page="current.data.value.meta.current_page"
          :last-page="current.data.value.meta.last_page"
          @change="setQuery({ page: $event })"
        />
      </div>
    </div>
  </section>
</template>
