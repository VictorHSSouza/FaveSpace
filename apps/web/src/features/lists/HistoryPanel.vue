<script setup lang="ts">
import { ref, computed } from 'vue';
import { useQuery } from '@tanstack/vue-query';
import { page, send, message } from '../../lib/http';
import { notify } from '../../lib/feedback';
import { queryClient } from '../../lib/query';
import { date, score } from '../../lib/format';
import type { Review } from '../../types/api';
import AsyncState from '../../components/ui/AsyncState.vue';
import PaginationBar from '../../components/ui/PaginationBar.vue';
import ConfirmDialog from '../../components/ui/ConfirmDialog.vue';
const props = defineProps<{ listId: number; seasonId?: number; owner: boolean }>();
const tab = ref<'reviews' | 'scores'>('reviews'),
  number = ref(1),
  removing = ref<number>(),
  busy = ref(false);
const base = computed(
  () => `/anime/lists/${props.listId}${props.seasonId ? `/seasons/${props.seasonId}` : ''}`,
);
const history = useQuery({
  queryKey: ['list-history', base, tab, number],
  queryFn: ({ signal }) =>
    page<Review & { score: number }>(
      `${base.value}/history/${tab.value}`,
      { page: number.value },
      signal,
    ),
});
async function visibility(review: Review) {
  busy.value = true;
  try {
    await send('patch', `${base.value}/reviews/${review.id}`, { is_public: !review.is_public });
    await history.refetch();
    await queryClient.invalidateQueries({ queryKey: ['list'] });
    notify('Visibilidade atualizada.');
  } catch (error) {
    notify(message(error), true);
  } finally {
    busy.value = false;
  }
}
async function remove() {
  busy.value = true;
  try {
    await send('delete', `${base.value}/reviews/${removing.value}`);
    removing.value = undefined;
    await history.refetch();
    await queryClient.invalidateQueries({ queryKey: ['list'] });
    notify('Review excluída.');
  } catch (error) {
    notify(message(error), true);
  } finally {
    busy.value = false;
  }
}
</script>
<template>
  <section class="reading-section">
    <div class="section-heading">
      <h2>Histórico</h2>
      <div class="tabs">
        <button
          :class="{ selected: tab === 'reviews' }"
          @click="
            tab = 'reviews';
            number = 1;
          "
        >
          Reviews</button
        ><button
          :class="{ selected: tab === 'scores' }"
          @click="
            tab = 'scores';
            number = 1;
          "
        >
          Notas
        </button>
      </div>
    </div>
    <AsyncState
      :loading="history.isPending.value"
      :error="history.error.value"
      :empty="!history.data.value?.data.length"
      title="Uma história ainda por escrever"
      @retry="history.refetch()"
      ><article v-for="item in history.data.value?.data" :key="item.id" class="panel review-card">
        <span class="eyebrow">{{ date(item.created_at) }}</span
        ><template v-if="tab === 'reviews'"
          ><p class="prose">{{ item.review }}</p>
          <div class="actions spread">
            <RouterLink
              class="text-link"
              :to="`/reviews/${seasonId ? 'anime' : 'franchise'}/${item.id}`"
              >Abrir discussão →</RouterLink
            >
            <div v-if="owner" class="actions">
              <button class="text-link" :disabled="busy" @click="visibility(item)">
                {{ item.is_public ? 'Tornar privada' : 'Tornar pública' }}</button
              ><button class="text-link danger" :disabled="busy" @click="removing = item.id">
                Excluir
              </button>
            </div>
          </div></template
        >
        <p v-else class="inline-score">{{ score(item.score) }} / 10</p>
      </article>
      <PaginationBar
        v-if="history.data.value"
        :current="number"
        :last="history.data.value.meta.last_page"
        @change="number = $event" /></AsyncState
    ><ConfirmDialog
      :open="!!removing"
      title="Excluir esta review?"
      :busy="busy"
      @close="removing = undefined"
      @confirm="remove"
      ><p>
        A review e suas interações serão removidas. Esta ação não pode ser desfeita.
      </p></ConfirmDialog
    >
  </section>
</template>
