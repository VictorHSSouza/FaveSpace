<script setup lang="ts">
import { computed, reactive, ref, watch } from 'vue';
import { useQuery } from '@tanstack/vue-query';
import type { ListEntry, SeasonEntry, Status } from '../../types/api';
import { listForm, listPatch, createListBody, rebaseDraft, numberOrNull } from './form';
import { resource, send, statusOf } from '../../lib/http';
import { changed } from '../../lib/query';
import { useAction } from '../../lib/action';
import { canWrite } from '../auth/session';
import { statusLabel } from '../../lib/format';
import { useOwnProfile, requireAudience } from '../profiles/privacy';
import FieldErrors from '../../components/ui/FieldErrors.vue';
import VisibilitySelect from '../../components/ui/VisibilitySelect.vue';
const props = defineProps<{ entry?: ListEntry; season?: SeasonEntry; franchiseId?: number }>();
const emit = defineEmits<{ saved: [entry: ListEntry | SeasonEntry]; cancel: [] }>();
const target = ref<ListEntry | SeasonEntry | undefined>(props.season ?? props.entry);
const ownProfile = useOwnProfile();
const initial = ref(listForm(target.value, props.entry));
const form = reactive({ ...initial.value });
const reviewAudienceChosen = ref(false),
  historyAudienceChosen = ref(false);
watch(
  () => form.visibility,
  (value) => {
    if (!initial.value.review && !reviewAudienceChosen.value) form.review_visibility = value;
    if (!target.value && !historyAudienceChosen.value) form.history_visibility = value;
  },
);
const currentId = () => target.value?.reviews?.find((item) => item.is_current)?.id ?? null;
const { busy, error, remaining, run } = useAction();
const conflict = ref(false),
  reloaded = ref(false);
const statuses = useQuery({
  queryKey: ['statuses'],
  queryFn: ({ signal }) => resource<Status[]>('/anime/lists/statuses', signal),
  staleTime: Infinity,
});
const completed = computed(
  () => statuses.data.value?.find((item) => item.status === 'Completed')?.id,
);
async function save() {
  if (conflict.value) return;
  const success = await run(async () => {
    await requireAudience(
      () => ownProfile.refetch(),
      [form.visibility, form.review_visibility, form.history_visibility],
    );
    const selectedCompleted =
      completed.value != null && numberOrNull(form.status_id) === completed.value;
    if (
      !props.season &&
      selectedCompleted &&
      (!target.value || numberOrNull(form.status_id) !== initial.value.status_id) &&
      !form.review.trim() &&
      !initial.value.review.trim()
    )
      throw new Error('Escreva uma review para concluir esta franquia.');
    const body = target.value
      ? listPatch(initial.value, form, currentId(), Boolean(props.season))
      : createListBody(props.franchiseId!, initial.value, form);
    if (target.value && !Object.keys(body).length) {
      emit('cancel');
      return;
    }
    const path = props.season
      ? `/anime/lists/${props.entry!.id}/seasons/${props.season.id}`
      : props.entry
        ? `/anime/lists/${props.entry.id}`
        : '/anime/lists';
    const result = await send<{ data: ListEntry | SeasonEntry }>(
      target.value ? 'patch' : 'post',
      path,
      body,
    );
    await changed('list', 'lists', 'feed', 'history', 'review', 'profile');
    emit('saved', result.data);
  });
  if (!success && statusOf(error.value) === 409) {
    conflict.value = true;
    reloaded.value = false;
  }
}
async function reload() {
  await run(async () => {
    const latest = await resource<ListEntry>(`/anime/lists/${props.entry!.id}`);
    const next = props.season
      ? latest.seasons?.find((item) => item.id === props.season!.id)
      : latest;
    if (!next) throw new Error('Esta entrada não está mais disponível.');
    const baseline = listForm(next, latest);
    Object.assign(form, rebaseDraft(initial.value, form, baseline));
    initial.value = baseline;
    target.value = next;
    conflict.value = false;
    reloaded.value = true;
  });
}
</script>
<template>
  <form class="stack" @submit.prevent="save">
    <FieldErrors :error="error" />
    <p v-if="conflict" class="notice">
      Seu rascunho foi preservado.
      <button type="button" class="text-button" :disabled="busy" @click="reload">
        Recarregar dados para revisar
      </button>
    </p>
    <p v-if="reloaded" class="notice" role="status">
      Dados atualizados. Revise os campos antes de salvar novamente.
    </p>
    <p v-if="statuses.error.value" class="muted small" role="status">
      Não foi possível carregar os status. Os demais campos continuam disponíveis.
      <button type="button" class="text-button" @click="statuses.refetch()">
        Tentar novamente
      </button>
    </p>
    <p
      v-else-if="statuses.data.value && !statuses.data.value.length"
      class="muted small"
      role="status"
    >
      Nenhum status está configurado no catálogo. Os demais campos continuam disponíveis.
    </p>
    <div class="form-grid">
      <label
        >Status<select
          v-model="form.status_id"
          :disabled="
            !statuses.data.value?.length ||
            (Boolean(season) && entry?.status?.status === 'Completed')
          "
        >
          <option :value="null">Sem status</option>
          <option v-if="initial.status_id && !statuses.data.value" :value="initial.status_id">
            {{ statusLabel(target?.status?.status) }}
          </option>
          <option v-for="item in statuses.data.value" :key="item.id" :value="item.id">
            {{ statusLabel(item.status) }}
          </option></select
        ><FieldErrors :error="error" field="status_id" /></label
      ><label
        >Progresso<input
          v-model.number="form.progress"
          type="number"
          min="0"
          step="1"
          placeholder="Episódios assistidos" /><FieldErrors
          :error="error"
          field="progress" /></label
      ><label
        >Nota pessoal<input
          v-model.number="form.score"
          aria-label="Nota pessoal"
          :aria-describedby="season ? undefined : 'list-score-help'"
          type="number"
          min="0"
          max="10"
          step="0.1"
          placeholder="0 a 10" /><small v-if="!season" id="list-score-help" class="muted"
          >Sem nota manual, usamos a média das temporadas.</small
        ><FieldErrors :error="error" field="score"
      /></label>
    </div>
    <label
      >Review<textarea
        v-model="form.review"
        aria-label="Review"
        aria-describedby="list-review-help"
        rows="5"
        maxlength="1000"
        placeholder="Sua opinião sobre a obra" /><small id="list-review-help" class="muted"
        >{{ form.review.length }}/1000 · Texto diferente cria uma versão. Deixar vazio preserva a
        review atual.</small
      ><FieldErrors :error="error" field="review" /></label
    ><VisibilitySelect
      v-if="!season"
      v-model="form.visibility"
      label="Audiência da lista"
    /><VisibilitySelect
      v-model="form.review_visibility"
      label="Audiência da review"
      @update:model-value="reviewAudienceChosen = true"
    /><VisibilitySelect
      v-model="form.history_visibility"
      label="Audiência do histórico"
      @update:model-value="historyAudienceChosen = true"
    />
    <p class="muted small">
      O perfil e a lista também limitam quem pode acessar suas reviews e o histórico.
    </p>
    <label v-if="!season" class="check"
      ><input v-model="form.favorite" type="checkbox" />Destacar na minha lista</label
    >
    <p
      v-if="!season && numberOrNull(form.status_id) === completed && completed != null"
      class="muted small"
    >
      Concluir a franquia exige uma review e marca todas as suas temporadas como concluídas.
    </p>
    <p v-if="entry?.needs_review" class="muted small">
      Esta lista antiga está concluída sem review. Você pode editar outros campos ou escrever sua
      review agora.
    </p>
    <p v-if="remaining" class="muted small">Aguarde {{ remaining }} segundos.</p>
    <div class="actions">
      <button type="button" :disabled="busy" @click="emit('cancel')">Cancelar</button
      ><button class="button primary" :disabled="busy || conflict || !canWrite()">
        {{ busy ? 'Salvando…' : 'Salvar' }}
      </button>
    </div>
  </form>
</template>
