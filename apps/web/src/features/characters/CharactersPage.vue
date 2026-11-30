<script setup lang="ts">
import { computed } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { useSearchQuery, pageNumber } from '../../lib/routeState';
import { useCharacterCatalog, useCharacterLibrary } from './queries';
import CharacterCard from './CharacterCard.vue';
import AppInput from '../../components/ui/AppInput.vue';
import AppSelect from '../../components/ui/AppSelect.vue';
import PageHeading from '../../components/ui/PageHeading.vue';
import AppTabs from '../../components/ui/AppTabs.vue';
import AsyncState from '../../components/ui/AsyncState.vue';
import PaginationBar from '../../components/ui/PaginationBar.vue';
import ButtonLink from '../../components/ui/ButtonLink.vue';
const route = useRoute(),
  router = useRouter();
const { search, submit } = useSearchQuery();
const own = computed(() => route.query.aba === 'biblioteca');
const currentPage = computed(() => pageNumber(route.query.page));
const term = computed(() => (typeof route.query.q === 'string' ? route.query.q : undefined));
const sorting = computed({
  get: () =>
    route.query.sort === 'name' ? 'name' : route.query.sort === 'tier' ? 'tier' : 'score',
  set: (value: string) =>
    void router.replace({ query: { ...route.query, sort: value, page: undefined } }),
});
const catalog = useCharacterCatalog(
  currentPage,
  computed(() => term.value || ''),
  computed(() => !own.value),
);
const library = useCharacterLibrary(
  currentPage,
  computed(() => ({
    q: term.value,
    sort: sorting.value,
    order: sorting.value === 'score' ? 'desc' : 'asc',
  })),
  own,
);
const loading = computed(() => (own.value ? library.isPending.value : catalog.isPending.value));
const error = computed(() => (own.value ? library.error.value : catalog.error.value));
const meta = computed(() => (own.value ? library.data.value?.meta : catalog.data.value?.meta));
const cards = computed(() =>
  own.value
    ? library.data.value?.data.map((entry) => ({ character: entry.character, score: entry.score }))
    : catalog.data.value?.data.map((character) => ({ character, score: undefined })),
);
</script>
<template>
  <PageHeading
    ><div>
      <h1>Personagens</h1>
      <p>Explore personagens e organize suas notas, tiers e resenhas.</p>
    </div>
    <ButtonLink to="/tierlist?categoria=character">Minha TierList</ButtonLink></PageHeading
  ><AppTabs label="Personagens"
    ><button
      id="characters-catalog-tab"
      role="tab"
      :aria-selected="!own"
      :tabindex="own ? -1 : 0"
      aria-controls="characters-panel"
      @click="router.replace({ query: { aba: 'catalogo' } })"
    >
      Explorar</button
    ><button
      id="characters-library-tab"
      role="tab"
      :aria-selected="own"
      :tabindex="own ? 0 : -1"
      aria-controls="characters-panel"
      @click="router.replace({ query: { aba: 'biblioteca' } })"
    >
      Minha biblioteca
    </button></AppTabs
  >
  <form class="my-6 flex flex-wrap items-end gap-4" role="search" @submit.prevent="submit">
    <label class="flex min-w-0 flex-1 flex-col gap-2 text-sm"
      >Pesquisar personagens<AppInput
        v-model="search"
        type="search"
        placeholder="Nome ou apelido" /></label
    ><label v-if="own" class="flex flex-col gap-2 text-sm"
      >Ordenar por<AppSelect v-model="sorting"
        ><option value="score">Maior nota</option>
        <option value="name">Nome (A–Z)</option>
        <option value="tier">Melhores tiers</option></AppSelect
      ></label
    >
  </form>
  <section
    id="characters-panel"
    role="tabpanel"
    :aria-labelledby="own ? 'characters-library-tab' : 'characters-catalog-tab'"
  >
    <AsyncState
      :loading="loading"
      :error="error"
      :empty="!cards?.length"
      :empty-title="
        own ? 'Sua biblioteca de personagens está vazia' : 'Nenhum personagem encontrado'
      "
      @retry="own ? library.refetch() : catalog.refetch()"
      ><div class="grid grid-cols-[repeat(auto-fill,minmax(min(100%,150px),1fr))] gap-4">
        <CharacterCard
          v-for="item in cards"
          :key="item.character.id"
          :character="item.character"
          :score="item.score"
        />
      </div>
      <PaginationBar
        :meta="meta"
        @change="router.replace({ query: { ...route.query, page: $event } })"
    /></AsyncState>
  </section>
</template>
