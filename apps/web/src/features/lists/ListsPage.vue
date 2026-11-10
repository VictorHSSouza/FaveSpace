<script setup lang="ts">
import { ref } from 'vue';
import { useQuery } from '@tanstack/vue-query';
import { Library, ArrowUpRight, Lock, Globe, Star } from 'lucide-vue-next';
import { currentUser } from '../auth/session';
import { page } from '../../lib/http';
import { score, statusLabel, safeUrl } from '../../lib/format';
import type { ListEntry } from '../../types/api';
import AsyncState from '../../components/ui/AsyncState.vue';
import PaginationBar from '../../components/ui/PaginationBar.vue';
const number = ref(1);
const { data, isPending, error, refetch } = useQuery({
  queryKey: ['lists', currentUser.value?.id, number],
  queryFn: ({ signal }) => page<ListEntry>('/anime/lists', { page: number.value }, signal),
});
</script>
<template>
  <div class="page-heading">
    <div>
      <span class="eyebrow"><Library :size="15" />CADA HISTÓRIA NO SEU TEMPO</span>
      <h1>Minha <em>lista.</em></h1>
      <p class="subtitle">O que você acompanha, o que já viveu e o que ainda vem por aí.</p>
    </div>
    <RouterLink class="button secondary" to="/explorar"
      >Encontrar animes <ArrowUpRight :size="17"
    /></RouterLink>
  </div>
  <AsyncState
    :loading="isPending"
    :error="error"
    :empty="!data?.data.length"
    title="Sua próxima história começa aqui"
    description="Explore o catálogo e escolha uma franquia para acompanhar."
    @retry="refetch"
    ><template #action
      ><RouterLink class="button" to="/explorar">Explorar animes</RouterLink></template
    >
    <div class="list-grid">
      <RouterLink
        v-for="entry in data?.data"
        :key="entry.id"
        :to="`/listas/${entry.id}`"
        class="panel list-card"
        ><img
          v-if="safeUrl(entry.franchise.image)"
          :src="safeUrl(entry.franchise.image)"
          alt=""
          loading="lazy" />
        <div>
          <span class="status-chip">{{ statusLabel(entry.status?.status) }}</span>
          <h2>{{ entry.franchise.title }}</h2>
          <p class="muted">{{ entry.progress ?? 0 }} episódios acompanhados</p>
          <span class="inline-score"
            ><Star :size="14" />{{ score(entry.score) }}<span>/10</span></span
          >
          <p class="list-visibility">
            <Globe v-if="entry.is_public" :size="13" /><Lock v-else :size="13" />{{
              entry.is_public ? 'Lista pública' : 'Só você'
            }}
          </p>
        </div>
        <ArrowUpRight :size="18"
      /></RouterLink>
    </div>
    <PaginationBar
      v-if="data"
      :current="number"
      :last="data.meta.last_page"
      @change="number = $event"
  /></AsyncState>
</template>
