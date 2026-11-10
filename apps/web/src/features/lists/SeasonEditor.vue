<script setup lang="ts">
import { reactive, ref } from 'vue';
import { useQuery } from '@tanstack/vue-query';
import { resource, send, message } from '../../lib/http';
import { queryClient } from '../../lib/query';
import { notify } from '../../lib/feedback';
import { statusLabel } from '../../lib/format';
import type { SeasonEntry, Status } from '../../types/api';
const props = defineProps<{ listId: number; season: SeasonEntry; completed?: boolean }>();
const emit = defineEmits<{ saved: [] }>();
const form = reactive({
  status_id: props.season.status_id ?? '',
  progress: props.season.progress ?? '',
  score: props.season.score ?? '',
  review: '',
  review_is_public: true,
});
const statuses = useQuery({
  queryKey: ['list-statuses'],
  queryFn: () => resource<Status[]>('/anime/list-statuses'),
  staleTime: Infinity,
});
const busy = ref(false),
  error = ref<unknown>();
async function save() {
  busy.value = true;
  error.value = undefined;
  try {
    await send('patch', `/anime/lists/${props.listId}/seasons/${props.season.id}`, {
      ...form,
      status_id: form.status_id === '' ? null : Number(form.status_id),
      progress: form.progress === '' ? null : Number(form.progress),
      score: form.score === '' ? null : Number(form.score),
    });
    await queryClient.invalidateQueries({
      predicate: (q) => ['list', 'list-history', 'lists', 'feed'].includes(String(q.queryKey[0])),
    });
    notify('Temporada atualizada.');
    form.review = '';
    emit('saved');
  } catch (caught) {
    error.value = caught;
  } finally {
    busy.value = false;
  }
}
</script>
<template>
  <form class="form-stack" @submit.prevent="save">
    <p v-if="error" class="alert error" role="alert">{{ message(error) }}</p>
    <div class="form-grid">
      <label
        >Status<select v-model="form.status_id" :disabled="completed">
          <option value="">Sem status</option>
          <option v-for="status in statuses.data.value" :key="status.id" :value="status.id">
            {{ statusLabel(status.status) }}
          </option>
        </select></label
      ><label>Episódios<input v-model="form.progress" type="number" min="0" step="1" /></label
      ><label>Nota<input v-model="form.score" type="number" min="0" max="10" step="0.1" /></label>
    </div>
    <label
      >Nova review desta temporada<textarea
        v-model="form.review"
        maxlength="1000"
        rows="3"
      /></label
    ><label class="check"
      ><input v-model="form.review_is_public" type="checkbox" />Review pública, quando a lista
      também for pública</label
    ><button class="button" :disabled="busy || !statuses.data.value">
      {{ busy ? 'Salvando…' : 'Salvar temporada' }}
    </button>
  </form>
</template>
