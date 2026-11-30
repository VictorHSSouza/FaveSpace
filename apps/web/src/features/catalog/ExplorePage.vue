<script setup lang="ts">
import { computed } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { Search } from 'lucide-vue-next';
import { useSearchQuery, pageNumber } from '../../lib/routeState';
import { useCatalogQuery } from './queries';
import { workView } from './presentation';
import ButtonLink from '../../components/ui/ButtonLink.vue';
import PageHeading from '../../components/ui/PageHeading.vue';
import AppTabs from '../../components/ui/AppTabs.vue';
import AppInput from '../../components/ui/AppInput.vue';
import AsyncState from '../../components/ui/AsyncState.vue';
import PaginationBar from '../../components/ui/PaginationBar.vue';
import WorkCard from '../../components/work/WorkCard.vue';
const route = useRoute(),
  router = useRouter();
const { search, submit } = useSearchQuery();
const kind = computed(() => (route.query.tipo === 'anime' ? 'anime' : 'franchise'));
const currentPage = computed(() => pageNumber(route.query.page));
const catalog = useCatalogQuery(kind, route, currentPage);
const works = computed(
  () => catalog.data.value?.data.map((item) => workView(item, kind.value)) ?? [],
);
</script>
<template>
  <PageHeading>
    <div>
      <h1>Explorar</h1>
      <p>Encontre sua próxima obra</p>
    </div>
    <ButtonLink to="/personagens">Explorar personagens</ButtonLink>
  </PageHeading>
  <form class="my-6 max-w-xl" role="search" @submit.prevent="submit">
    <label class="flex items-center gap-3 rounded-lg border border-line bg-subtle px-3"
      ><Search class="size-4 shrink-0 text-muted" /><AppInput
        v-model="search"
        type="search"
        aria-label="Buscar no catálogo"
        placeholder="Buscar no catálogo"
        class="min-h-10 border-0 bg-transparent text-sm shadow-none"
    /></label>
  </form>
  <AppTabs label="Tipo de catálogo">
    <button
      :tabindex="kind === 'franchise' ? 0 : -1"
      id="catalog-franchises"
      role="tab"
      aria-controls="catalog-results"
      :aria-selected="kind === 'franchise'"
      @click="router.replace({ query: { ...route.query, tipo: 'franchise', page: undefined } })"
    >
      Franquias</button
    ><button
      :tabindex="kind === 'anime' ? 0 : -1"
      id="catalog-anime"
      role="tab"
      aria-controls="catalog-results"
      :aria-selected="kind === 'anime'"
      @click="router.replace({ query: { ...route.query, tipo: 'anime', page: undefined } })"
    >
      Animes
    </button>
  </AppTabs>
  <section
    id="catalog-results"
    role="tabpanel"
    :aria-labelledby="kind === 'anime' ? 'catalog-anime' : 'catalog-franchises'"
  >
    <AsyncState
      :loading="catalog.isPending.value"
      :error="catalog.error.value"
      :empty="!catalog.data.value?.data.length"
      empty-title="Nenhum resultado encontrado"
      @retry="catalog.refetch()"
      ><div class="grid grid-cols-[repeat(auto-fill,minmax(min(100%,200px),1fr))] gap-5 py-6">
        <WorkCard v-for="work in works" :key="`${work.kind}-${work.id}`" :work="work" />
      </div>
      <PaginationBar
        :meta="catalog.data.value?.meta"
        @change="router.replace({ query: { ...route.query, page: $event } })"
    /></AsyncState>
  </section>
</template>
