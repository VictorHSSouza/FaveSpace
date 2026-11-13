<script setup lang="ts">
import { computed, ref, watch, onUnmounted } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { useQuery } from '@tanstack/vue-query';
import { Search } from 'lucide-vue-next';
import type { Anime, Franchise } from '../../types/api';
import { page } from '../../lib/http';
import AsyncState from '../../components/ui/AsyncState.vue';
import CoverImage from '../../components/ui/CoverImage.vue';
import PaginationBar from '../../components/ui/PaginationBar.vue';
const route = useRoute(),
  router = useRouter(),
  search = ref(String(route.query.q || ''));
let timer: ReturnType<typeof setTimeout> | undefined;
watch(search, (value) => {
  clearTimeout(timer);
  timer = setTimeout(() => {
    void router.replace({ query: { ...route.query, q: value || undefined, page: undefined } });
  }, 350);
});
onUnmounted(() => clearTimeout(timer));
watch(
  () => route.query.q,
  (value) => {
    if (String(value || '') !== search.value) search.value = String(value || '');
  },
);
const kind = computed(() => (route.query.tipo === 'anime' ? 'anime' : 'franchise'));
const currentPage = computed(() => Math.max(1, Number(route.query.page) || 1));
const catalog = useQuery({
  queryKey: ['catalog', kind, () => route.query.q, currentPage],
  queryFn: ({ signal }) =>
    page<Anime | Franchise>(
      `/anime${kind.value === 'franchise' ? '/franchises' : ''}${route.query.q ? '/search' : ''}`,
      { q: route.query.q, page: currentPage.value },
      signal,
    ),
});
</script>
<template>
  <header class="page-heading"><h1>Explorar</h1></header>
  <div class="content-pad">
    <label class="search-field"
      ><Search /><input
        v-model="search"
        type="search"
        aria-label="Buscar no catálogo"
        placeholder="Buscar no catálogo"
    /></label>
  </div>
  <div class="tabs" role="tablist" aria-label="Tipo de catálogo">
    <button
      id="catalog-franchises"
      role="tab"
      aria-controls="catalog-results"
      :aria-selected="kind === 'franchise'"
      @click="router.replace({ query: { ...route.query, tipo: 'franchise', page: undefined } })"
    >
      Franquias</button
    ><button
      id="catalog-anime"
      role="tab"
      aria-controls="catalog-results"
      :aria-selected="kind === 'anime'"
      @click="router.replace({ query: { ...route.query, tipo: 'anime', page: undefined } })"
    >
      Animes
    </button>
  </div>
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
      ><div class="catalog-grid">
        <RouterLink
          v-for="item in catalog.data.value?.data"
          :key="item.id"
          class="catalog-item"
          :to="`/${kind === 'anime' ? 'animes' : 'franquias'}/${item.id}`"
          ><CoverImage
            :src="item.image || ('images' in item ? item.images?.[0]?.url : null)"
            :title="item.title"
          />
          <h2>{{ item.title }}</h2>
          <p class="muted small">{{ kind === 'anime' ? 'Anime' : 'Franquia' }}</p></RouterLink
        >
      </div>
      <PaginationBar
        :meta="catalog.data.value?.meta"
        @change="router.replace({ query: { ...route.query, page: $event } })"
    /></AsyncState>
  </section>
</template>
<style scoped>
.search-field {
  display: flex;
  flex-direction: row;
  align-items: center;
  gap: 10px;
}
.search-field svg {
  color: var(--muted);
}
.catalog-grid {
  display: grid;
  grid-template-columns: repeat(3, minmax(0, 1fr));
  gap: 22px 15px;
  padding: 20px;
}
.catalog-item {
  min-width: 0;
}
.catalog-item :deep(.cover) {
  width: 100%;
  height: auto;
  aspect-ratio: 3/4;
}
.catalog-item h2 {
  font-size: 13px;
  margin-top: 8px;
  overflow-wrap: anywhere;
}
@media (max-width: 490px) {
  .catalog-grid {
    grid-template-columns: repeat(2, minmax(0, 1fr));
    padding: 16px;
  }
}
</style>
