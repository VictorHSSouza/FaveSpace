<script setup lang="ts">
import { useHistoryActions } from './useHistoryActions';
import AppTabs from '../../components/ui/AppTabs.vue';
import ButtonLink from '../../components/ui/ButtonLink.vue';
import { useHistoryQuery } from './queries';

import AppButton from '../../components/ui/AppButton.vue';

import { ref } from 'vue';

import { date, score } from '../../lib/format';

import { canWrite } from '../auth/session';
import AsyncState from '../../components/ui/AsyncState.vue';
import PaginationBar from '../../components/ui/PaginationBar.vue';
import FieldErrors from '../../components/ui/FieldErrors.vue';
import ConfirmDialog from '../../components/ui/ConfirmDialog.vue';
import VisibilitySelect from '../profiles/VisibilitySelect.vue';

const props = defineProps<{
  listId: number;
  seasonId?: number;
  owner: boolean;
  completed?: boolean;
}>();
const kind = ref<'reviews' | 'scores'>('reviews'),
  currentPage = ref(1);
const history = useHistoryQuery(props, kind, currentPage);
const { busy, error, removing, visibility, remove } = useHistoryActions(props);
</script>
<template>
  <AppTabs label="Histórico">
    <button
      :tabindex="kind === 'reviews' ? 0 : -1"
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
      :tabindex="kind === 'scores' ? 0 : -1"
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
  </AppTabs>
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
      ><article
        v-for="item in history.data.value?.data"
        :key="item.id"
        class="border-b border-line py-5 hover:bg-subtle"
      >
        <template v-if="'review' in item"
          ><div class="flex items-start justify-between gap-3 [&>div]:min-w-0">
            <ButtonLink
              class="justify-start border-0 p-0 text-xs"
              :to="`/reviews/${seasonId ? 'anime' : 'franchise'}/${item.id}`"
              variant="ghost"
              >Versão {{ item.version_number }} {{ item.is_current ? '· Atual' : '' }}</ButtonLink
            ><span class="text-xs text-muted">{{ date(item.created_at) }}</span>
          </div>
          <p class="wrap-anywhere whitespace-pre-wrap">{{ item.review }}</p>
          <div v-if="owner" class="mt-3 flex flex-wrap items-center gap-3">
            <VisibilitySelect
              label="Audiência desta versão"
              :model-value="item.visibility"
              :disabled="busy || !canWrite()"
              @update:model-value="visibility(item, $event)"
            /><AppButton
              class="text-xs"
              :disabled="busy || !canWrite() || (completed && !seasonId && item.is_current)"
              @click="removing = item"
              variant="ghost"
            >
              Excluir versão
            </AppButton>
          </div></template
        ><template v-else
          ><strong>{{ score(item.score) }} / 10</strong>
          <p class="text-xs text-muted">{{ date(item.created_at) }}</p></template
        >
      </article>
      <PaginationBar :meta="history.data.value?.meta" @change="currentPage = $event"
    /></AsyncState>
  </section>
  <ConfirmDialog v-if="removing" title="Excluir versão?" :busy="busy" @close="removing = undefined"
    ><p>Excluir remove esta versão e suas interações. Nenhuma versão antiga será promovida.</p>
    <div class="mt-5 flex flex-wrap items-center gap-3">
      <AppButton :disabled="busy" @click="removing = undefined">Cancelar</AppButton
      ><AppButton :disabled="busy" @click="remove" variant="danger">Excluir versão</AppButton>
    </div></ConfirmDialog
  >
</template>
