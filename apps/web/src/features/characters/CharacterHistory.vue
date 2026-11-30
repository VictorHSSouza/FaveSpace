<script setup lang="ts">
import { ref } from 'vue';
import { useCharacterHistory } from './queries';
import { useCharacterActions } from './useCharacterActions';
import { canWrite } from '../auth/session';
import AsyncState from '../../components/ui/AsyncState.vue';
import PaginationBar from '../../components/ui/PaginationBar.vue';
import AppButton from '../../components/ui/AppButton.vue';
import ConfirmDialog from '../../components/ui/ConfirmDialog.vue';
import FieldErrors from '../../components/ui/FieldErrors.vue';
import VisibilitySelect from '../profiles/VisibilitySelect.vue';
import type { Review } from '../reviews/types';
const props = defineProps<{ id: number }>();
const currentPage = ref(1);
const history = useCharacterHistory(props.id, currentPage);
const { busy, error, version } = useCharacterActions();
const deleting = ref<Review>();
async function remove() {
  if (await version(props.id, deleting.value!.id)) deleting.value = undefined;
}
</script>
<template>
  <section class="mt-8">
    <h2 class="mb-5 text-xl font-bold">Histórico de resenhas</h2>
    <FieldErrors :error="error" /><AsyncState
      :loading="history.isPending.value"
      :error="history.error.value"
      :empty="!history.data.value?.data.length"
      empty-title="Nenhuma versão acessível"
      @retry="history.refetch()"
      ><article
        v-for="item in history.data.value?.data"
        :key="item.id"
        class="flex flex-col gap-4 border-b border-line py-5"
      >
        <RouterLink :to="`/reviews/character/${item.id}`" class="text-sm font-semibold text-accent"
          >Versão {{ item.version_number }}{{ item.is_current ? ' · Atual' : '' }}</RouterLink
        >
        <p class="wrap-anywhere whitespace-pre-wrap">{{ item.review }}</p>
        <div class="flex flex-wrap items-end gap-3">
          <VisibilitySelect
            :model-value="item.visibility"
            label="Audiência desta versão"
            :disabled="busy || !canWrite()"
            @update:model-value="version(id, item.id, $event)"
          /><AppButton :disabled="busy || !canWrite()" @click="deleting = item"
            >Excluir versão</AppButton
          >
        </div>
      </article>
      <PaginationBar :meta="history.data.value?.meta" @change="currentPage = $event" /></AsyncState
    ><ConfirmDialog
      v-if="deleting"
      title="Excluir versão?"
      :busy="busy"
      @close="deleting = undefined"
      ><p>A exclusão remove esta versão e suas interações. Nenhuma versão antiga será promovida.</p>
      <AppButton class="mt-5" variant="danger" :disabled="busy" @click="remove"
        >Excluir versão</AppButton
      ></ConfirmDialog
    >
  </section>
</template>
