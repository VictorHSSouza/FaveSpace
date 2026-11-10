<script setup lang="ts">
import { computed, ref, watch, onUnmounted } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { useQuery } from '@tanstack/vue-query';
import { Search, SlidersHorizontal, Sparkles } from 'lucide-vue-next';
import { page } from '../../lib/http';
import type { Anime } from '../../types/api';
import AsyncState from '../../components/ui/AsyncState.vue';
import PaginationBar from '../../components/ui/PaginationBar.vue';
import AnimeCard from './AnimeCard.vue';
const route = useRoute(),
  router = useRouter();
const q = ref(String(route.query.q || ''));
let timer: ReturnType<typeof setTimeout>;
watch(q, (value) => {
  clearTimeout(timer);
  timer = setTimeout(() => {
    void router.replace({ query: { ...route.query, q: value || undefined, page: undefined } });
  }, 500);
});
watch(
  () => route.query.q,
  (value) => {
    q.value = String(value || '');
  },
);
onUnmounted(() => clearTimeout(timer));
const params = computed(() => ({
  q: route.query.q || undefined,
  type: route.query.type || undefined,
  sort: route.query.sort || 'popularity',
  order: route.query.sort === 'score' ? 'desc' : 'asc',
  page: Number(route.query.page) || 1,
}));
const { data, isPending, error, refetch } = useQuery({
  queryKey: ['catalog', params],
  queryFn: ({ signal }) => page<Anime>('/anime/search', params.value, signal),
});
function filter(key: string, event: Event) {
  const value = (event.target as HTMLSelectElement).value;
  void router.replace({ query: { ...route.query, [key]: value || undefined, page: undefined } });
}
</script>
<template>
  <div class="page-heading">
    <div>
      <span class="eyebrow"><Sparkles :size="14" />SEMPRE HÁ UMA NOVA HISTÓRIA</span>
      <h1>Seu próximo <em>favorito.</em></h1>
      <p class="subtitle">Explore universos, encontre histórias e descubra o que vem depois.</p>
    </div>
    <span class="outline-badge">CATÁLOGO DE ANIMES</span>
  </div>
  <section class="search-panel">
    <label class="search-box"
      ><Search :size="20" /><input
        v-model="q"
        type="search"
        aria-label="Pesquisar no catálogo"
        placeholder="Qual história você quer encontrar?"
    /></label>
    <div class="filter-row">
      <span><SlidersHorizontal :size="16" />Filtros</span
      ><label
        >Formato<select :value="route.query.type || ''" @change="filter('type', $event)">
          <option value="">Todos os formatos</option>
          <option value="TV">Séries de TV</option>
          <option value="MOVIE">Filmes</option>
          <option value="OVA">OVA</option>
          <option value="ONA">ONA</option>
          <option value="SPECIAL">Especiais</option>
        </select></label
      ><label
        >Ordenar<select :value="route.query.sort || 'popularity'" @change="filter('sort', $event)">
          <option value="popularity">Popularidade</option>
          <option value="score">Melhores notas</option>
          <option value="title">Título</option>
        </select></label
      >
    </div>
  </section>
  <div class="section-heading">
    <h2>{{ route.query.q ? `Resultados para “${route.query.q}”` : 'Histórias para explorar' }}</h2>
    <span class="muted">{{ data?.meta.total ?? '—' }} animes</span>
  </div>
  <AsyncState
    :loading="isPending"
    :error="error"
    :empty="!data?.data.length"
    title="Nenhuma história encontrada"
    description="Experimente outro nome ou ajuste os filtros."
    @retry="refetch"
    ><div class="anime-grid">
      <AnimeCard v-for="anime in data?.data" :key="anime.id" :anime="anime" />
    </div>
    <PaginationBar
      v-if="data"
      :current="data.meta.current_page"
      :last="data.meta.last_page"
      @change="router.replace({ query: { ...route.query, page: $event } })"
  /></AsyncState>
</template>
