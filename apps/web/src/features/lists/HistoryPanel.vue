<script setup lang="ts">
import { ref } from 'vue';
import { useQuery } from '@tanstack/vue-query';
import type { Review, ScoreRecord, Visibility } from '../../types/api';
import { page, send } from '../../lib/http';
import { date, score } from '../../lib/format';
import { useAction } from '../../lib/action';
import { changed } from '../../lib/query';
import { canWrite } from '../auth/session';
import AsyncState from '../../components/ui/AsyncState.vue';
import PaginationBar from '../../components/ui/PaginationBar.vue';
import FieldErrors from '../../components/ui/FieldErrors.vue';
import ConfirmDialog from '../../components/ui/ConfirmDialog.vue';
import VisibilitySelect from '../../components/ui/VisibilitySelect.vue';
import { useOwnProfile, requireAudience } from '../profiles/privacy';
const props = defineProps<{
  listId: number;
  seasonId?: number;
  owner: boolean;
  completed?: boolean;
}>();
const kind = ref<'reviews' | 'scores'>('reviews'),
  currentPage = ref(1);
const base = `/anime/lists/${props.listId}${props.seasonId ? '/seasons/' + props.seasonId : ''}`;
const history = useQuery({
  queryKey: ['history', props.listId, props.seasonId, kind, currentPage],
  queryFn: ({ signal }) =>
    page<Review | ScoreRecord>(
      `${base}/history/${kind.value}`,
      { page: currentPage.value },
      signal,
    ),
});
const { busy, error, run } = useAction();
const removing = ref<Review>();
const ownProfile = useOwnProfile();
async function visibility(review: Review, value: string) {
  await run(async () => {
    await requireAudience(() => ownProfile.refetch(), [value as Visibility]);
    await send('patch', `${base}/reviews/${review.id}`, { visibility: value as Visibility });
    await changed('history', 'list', 'lists', 'feed', 'review');
  });
}
async function remove() {
  await run(async () => {
    await send('delete', `${base}/reviews/${removing.value!.id}`);
    removing.value = undefined;
    await changed('history', 'list', 'lists', 'feed', 'review');
  });
}
</script>
<template>
  <div class="tabs" role="tablist" aria-label="Histórico">
    <button
      id="history-reviews-tab"
      role="tab"
      aria-controls="history-content"
      :aria-selected="kind === 'reviews'"
      @click="
        kind = 'reviews';
        currentPage = 1;
      "
    >
      Reviews</button
    ><button
      id="history-scores-tab"
      role="tab"
      aria-controls="history-content"
      :aria-selected="kind === 'scores'"
      @click="
        kind = 'scores';
        currentPage = 1;
      "
    >
      Notas
    </button>
  </div>
  <section
    id="history-content"
    role="tabpanel"
    :aria-labelledby="kind === 'reviews' ? 'history-reviews-tab' : 'history-scores-tab'"
  >
    <FieldErrors :error="error" /><AsyncState
      :loading="history.isPending.value"
      :error="history.error.value"
      :empty="!history.data.value?.data.length"
      empty-title="Nenhum registro acessível"
      @retry="history.refetch()"
      ><article v-for="item in history.data.value?.data" :key="item.id" class="row">
        <template v-if="'review' in item"
          ><div class="row-top">
            <RouterLink
              class="text-button small"
              :to="`/reviews/${seasonId ? 'anime' : 'franchise'}/${item.id}`"
              >Versão {{ item.version_number }} {{ item.is_current ? '· Atual' : '' }}</RouterLink
            ><span class="muted small">{{ date(item.created_at) }}</span>
          </div>
          <p class="body-text">{{ item.review }}</p>
          <div v-if="owner" class="actions" style="margin-top: 12px">
            <VisibilitySelect
              label="Audiência desta versão"
              :model-value="item.visibility"
              :disabled="busy || !canWrite()"
              @update:model-value="visibility(item, $event)"
            /><button
              class="text-button danger small"
              :disabled="busy || !canWrite() || (completed && !seasonId && item.is_current)"
              @click="removing = item"
            >
              Excluir versão
            </button>
          </div></template
        ><template v-else
          ><strong>{{ score(item.score) }} / 10</strong>
          <p class="muted small">{{ date(item.created_at) }}</p></template
        >
      </article>
      <PaginationBar :meta="history.data.value?.meta" @change="currentPage = $event"
    /></AsyncState>
  </section>
  <ConfirmDialog v-if="removing" title="Excluir versão?" :busy="busy" @close="removing = undefined"
    ><p>Excluir remove esta versão e suas interações. Nenhuma versão antiga será promovida.</p>
    <div class="actions" style="margin-top: 18px">
      <button :disabled="busy" @click="removing = undefined">Cancelar</button
      ><button class="danger" :disabled="busy" @click="remove">Excluir versão</button>
    </div></ConfirmDialog
  >
</template>
