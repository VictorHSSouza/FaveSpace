<script setup lang="ts">
import { computed, ref } from 'vue';
import { useQuery } from '@tanstack/vue-query';
import { useRoute, useRouter } from 'vue-router';
import type { ListEntry } from '../../types/api';
import { page } from '../../lib/http';
import { visibilityLabels, statusLabel, score } from '../../lib/format';
import AsyncState from '../../components/ui/AsyncState.vue';
import CoverImage from '../../components/ui/CoverImage.vue';
import PaginationBar from '../../components/ui/PaginationBar.vue';
import ConfirmDialog from '../../components/ui/ConfirmDialog.vue';
import ListEditor from './ListEditor.vue';
const route = useRoute(),
  router = useRouter(),
  selected = ref<ListEntry>();
const currentPage = computed(() => Math.max(1, Number(route.query.page) || 1));
const lists = useQuery({
  queryKey: ['lists', currentPage],
  queryFn: ({ signal }) => page<ListEntry>('/anime/lists', { page: currentPage.value }, signal),
});
</script>
<template>
  <header class="page-heading">
    <div>
      <h1>Minha lista</h1>
      <p>Suas obras, notas e reviews</p>
    </div>
    <RouterLink class="text-button small" to="/explorar">Adicionar franquia</RouterLink>
  </header>
  <p v-if="route.query.editar" class="notice">
    Escolha uma franquia para atualizar nota, status ou review.
  </p>
  <AsyncState
    :loading="lists.isPending.value"
    :error="lists.error.value"
    :empty="!lists.data.value?.data.length"
    empty-title="Sua lista está vazia"
    @retry="lists.refetch()"
    ><template #empty><RouterLink to="/explorar">Explorar catálogo</RouterLink></template>
    <article v-for="entry in lists.data.value?.data" :key="entry.id" class="row library-row">
      <div class="row-top">
        <RouterLink class="person" :to="`/listas/${entry.id}`"
          ><CoverImage :src="entry.franchise.image" :title="entry.franchise.title" />
          <div>
            <h2>{{ entry.franchise.title }}</h2>
            <p class="muted small">
              {{ statusLabel(entry.status?.status)
              }}<template v-if="entry.progress != null"> · {{ entry.progress }} episódios</template>
            </p>
            <span class="badge">{{ visibilityLabels[entry.visibility] }}</span>
          </div></RouterLink
        >
        <div class="library-actions">
          <strong class="library-score"
            >{{ score(entry.score) }}<small class="muted"> / 10</small></strong
          ><button
            class="text-button small"
            :aria-label="`Editar ${entry.franchise.title}`"
            @click="selected = entry"
          >
            Editar
          </button>
        </div>
      </div>
    </article>
    <PaginationBar
      :meta="lists.data.value?.meta"
      @change="router.replace({ query: { ...route.query, page: $event } })" /></AsyncState
  ><ConfirmDialog v-if="selected" title="Atualizar lista" @close="selected = undefined"
    ><ListEditor :entry="selected" @cancel="selected = undefined" @saved="selected = undefined"
  /></ConfirmDialog>
</template>
<style scoped>
.library-row {
  padding-top: 12px;
  padding-bottom: 12px;
}
.library-row .row-top {
  align-items: center;
}
.library-row h2 {
  font-size: 15px;
  overflow-wrap: anywhere;
}
.library-row .person {
  flex: 1;
}
.library-row .person > div {
  min-width: 0;
}
.library-row :deep(.cover) {
  width: 48px;
  height: 66px;
}
.library-actions {
  text-align: right;
  flex-shrink: 0;
}
.library-score {
  color: var(--accent);
  display: block;
  font-size: 17px;
  white-space: nowrap;
}
.library-score small {
  font-weight: 400;
  font-size: 11px;
}
</style>
