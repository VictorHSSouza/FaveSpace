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
import { score } from '../../lib/format';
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
  <header class="page-heading">
    <div>
      <h1>Explorar</h1>
      <p>Encontre sua próxima obra</p>
    </div>
  </header>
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
          <div class="catalog-info">
            <p
              class="catalog-score"
              v-if="
                ('score' in item
                  ? item.score
                  : 'score_average' in item
                    ? item.score_average
                    : null) != null
              "
            >
              ★
              {{
                score(
                  'score' in item
                    ? item.score
                    : 'score_average' in item
                      ? item.score_average
                      : null,
                )
              }}
              <span class="muted">/ 10</span>
            </p>
            <h2>{{ item.title }}</h2>
            <p class="muted small">
              {{ kind === 'anime' ? 'Anime' : 'Franquia'
              }}<template v-if="'episodes' in item && item.episodes != null">
                · {{ item.episodes }} {{ item.episodes === 1 ? 'episódio' : 'episódios' }}</template
              ><template v-if="'seasons_count' in item && item.seasons_count != null">
                · {{ item.seasons_count }}
                {{ item.seasons_count === 1 ? 'temporada' : 'temporadas' }}</template
              >
            </p>
            <div v-if="'genres' in item && item.genres?.length" class="catalog-tags">
              <span v-for="genre in item.genres.slice(0, 2)" :key="genre.id" class="badge">{{
                genre.name
              }}</span>
            </div>
          </div></RouterLink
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
  padding: 2px 12px;
  border: 1px solid var(--line);
  border-radius: 10px;
  background: var(--subtle);
}
.search-field input {
  background: transparent;
  border: 0;
  min-height: 48px;
}
.search-field svg {
  color: var(--muted);
}
.catalog-grid {
  display: grid;
  grid-template-columns: repeat(2, minmax(0, 1fr));
  gap: 14px;
  padding: 20px;
}
.catalog-item {
  min-width: 0;
  display: flex;
  border: 1px solid var(--line);
  border-radius: 11px;
  background: var(--subtle);
  overflow: hidden;
}
.catalog-item:hover {
  border-color: var(--muted);
}
.catalog-item :deep(.cover) {
  width: 98px;
  height: auto;
  min-height: 150px;
  border-radius: 0;
}
.catalog-info {
  padding: 14px 12px;
  min-width: 0;
}
.catalog-score {
  color: var(--accent);
  font-size: 12px;
  font-weight: 650;
}
.catalog-tags {
  display: flex;
  gap: 5px;
  flex-wrap: wrap;
  margin-top: 9px;
}
.catalog-tags .badge {
  border: 1px solid var(--line);
  border-radius: 4px;
  padding: 2px 5px;
}
.catalog-item h2 {
  font-size: 15px;
  margin: 7px 0;
  overflow-wrap: anywhere;
}
@media (max-width: 640px) {
  .catalog-grid {
    grid-template-columns: minmax(0, 1fr);
    padding: 16px;
  }
}
</style>
