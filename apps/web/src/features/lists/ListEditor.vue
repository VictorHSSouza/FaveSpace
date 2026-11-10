<script setup lang="ts">
import { reactive, ref, computed, watch } from 'vue';
import { useQuery } from '@tanstack/vue-query';
import { resource, send, fields, message } from '../../lib/http';
import { queryClient } from '../../lib/query';
import { notify } from '../../lib/feedback';
import { statusLabel } from '../../lib/format';
import type { ListEntry, Status } from '../../types/api';
const props = defineProps<{ entry?: ListEntry; franchiseId?: number }>();
const emit = defineEmits<{ saved: [entry: ListEntry]; cancel: [] }>();
const {
  data: statuses,
  error: statusError,
  refetch,
} = useQuery({
  queryKey: ['list-statuses'],
  queryFn: () => resource<Status[]>('/anime/list-statuses'),
  staleTime: Infinity,
});
const form = reactive({
  status_id: props.entry?.status_id ?? '',
  progress: props.entry?.progress ?? '',
  score: props.entry?.score_manual ? (props.entry.score ?? '') : '',
  is_public: props.entry?.is_public ?? false,
  favorite: props.entry?.favorite ?? false,
  review: '',
  review_is_public: true,
});
const busy = ref(false),
  error = ref<unknown>();
const validation = computed(() => fields(error.value));
watch(
  () => props.entry?.id,
  () => {
    form.status_id = props.entry?.status_id ?? '';
    form.progress = props.entry?.progress ?? '';
    form.score = props.entry?.score_manual ? (props.entry.score ?? '') : '';
    form.is_public = props.entry?.is_public ?? false;
    form.favorite = props.entry?.favorite ?? false;
    form.review = '';
  },
);
async function save() {
  busy.value = true;
  error.value = undefined;
  try {
    const body = {
      ...form,
      status_id: form.status_id === '' ? null : Number(form.status_id),
      progress: form.progress === '' ? null : Number(form.progress),
      score: form.score === '' ? null : Number(form.score),
      ...(props.entry ? {} : { franchise_id: props.franchiseId }),
    };
    const result = await send<{ data: ListEntry }>(
      props.entry ? 'patch' : 'post',
      props.entry ? `/anime/lists/${props.entry.id}` : '/anime/lists',
      body,
    );
    await queryClient.invalidateQueries({
      predicate: (q) =>
        ['lists', 'list', 'feed', 'franchise-reviews'].includes(String(q.queryKey[0])),
    });
    notify(props.entry ? 'Sua lista foi atualizada.' : 'Uma nova história na sua lista.');
    emit('saved', result.data);
  } catch (caught) {
    error.value = caught;
  } finally {
    busy.value = false;
  }
}
</script>
<template>
  <form class="form-stack" @submit.prevent="save">
    <p v-if="error" class="alert error" role="alert">
      {{ message(error)
      }}<span v-for="(errors, field) in validation" :key="field" class="field-error">{{
        errors[0]
      }}</span>
    </p>
    <div v-if="statusError" class="alert error">
      Não foi possível carregar os status.<button
        type="button"
        class="text-link"
        @click="refetch()"
      >
        Tentar novamente
      </button>
    </div>
    <div class="form-grid">
      <label
        >Status<select v-model="form.status_id" :disabled="!statuses">
          <option value="">Sem status</option>
          <option v-for="status in statuses" :key="status.id" :value="status.id">
            {{ statusLabel(status.status) }}
          </option>
        </select></label
      ><label
        >Progresso<input
          v-model="form.progress"
          type="number"
          min="0"
          step="1"
          placeholder="Episódios assistidos" /></label
      ><label
        >Nota pessoal<input
          v-model="form.score"
          type="number"
          min="0"
          max="10"
          step="0.1"
          placeholder="De 0 a 10"
        /><small>Sem nota manual, usamos a média das temporadas.</small></label
      >
    </div>
    <label
      >{{ entry ? 'Nova review' : 'Sua primeira review'
      }}<textarea
        v-model="form.review"
        rows="4"
        maxlength="1000"
        placeholder="O que essa história despertou em você?"
      /><small
        >{{ form.review.length }}/1000 · Uma nova review será adicionada ao seu histórico.</small
      ></label
    ><label class="check"
      ><input v-model="form.is_public" type="checkbox" />Tornar minha lista pública</label
    >
    <p class="muted small">Listas privadas e suas reviews ficam disponíveis apenas para você.</p>
    <p v-if="!entry?.reviews?.length" class="muted small">
      A primeira review acompanha a visibilidade da lista.
    </p>
    <label v-if="entry && entry.reviews?.length && form.is_public" class="check"
      ><input v-model="form.review_is_public" type="checkbox" />Publicar esta nova review</label
    ><label class="check"
      ><input v-model="form.favorite" type="checkbox" />Marcar como destaque na minha lista</label
    >
    <div class="actions">
      <button type="button" class="button secondary" :disabled="busy" @click="emit('cancel')">
        Cancelar</button
      ><button class="button" :disabled="busy || !statuses">
        {{ busy ? 'Salvando…' : 'Salvar na minha lista' }}
      </button>
    </div>
  </form>
</template>
