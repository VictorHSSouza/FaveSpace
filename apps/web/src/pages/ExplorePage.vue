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

// Uma busca para tudo, como no Instagram: "Tudo" mostra um pouco de cada tipo e as
// outras abas mostram só um, com paginação. Aba, busca e página ficam na URL.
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

// Sem busca, "Tudo" é a vitrine do catálogo de animes (com páginas).
const browsing = computed(() => tab.value === 'all' && !search.value);
const wants = (kind: Exclude<Tab, 'all'>) =>
  tab.value === kind || (tab.value === 'all' && (kind === 'animes' || !!search.value));
const pageFor = (kind: Exclude<Tab, 'all'>) =>
  tab.value === kind || browsing.value ? page.value : 1;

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
  <section class="flex flex-col divide-y divide-line page-x py-12 md:py-16">
    <PageHero
      eyebrow="Explorar"
      title="Encontre seu próximo favorito."
      subtitle="Pesquise animes, personagens e pessoas para seguir."
    />

    <div class="flex flex-col gap-6 py-8">
      <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between sm:gap-8">
        <SearchField
          :model-value="search"
          quiet
          placeholder="Buscar animes, personagens ou @pessoas…"
          class="sm:max-w-md"
          @update:model-value="setQuery({ q: $event })"
        />
        <p
          v-if="tab !== 'all' && total !== undefined"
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

      <!-- Uma aba só (ou a vitrine de animes sem busca) -->
      <div v-else class="flex flex-col gap-8">
        <SeasonFriendsCarousel v-if="browsing" class="border-b border-line pb-10" />
        <SuggestedPeople v-if="browsing" class="border-b border-line pb-10" />
        <QuoteRanking v-if="browsing" class="border-b border-line pb-10" />
        <template v-if="tab === 'people' && !search">
          <p class="text-muted">Digite um nome ou @usuário para encontrar pessoas.</p>
          <SuggestedPeople title="Ou comece por aqui" />
        </template>
        <AsyncState
          v-else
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
