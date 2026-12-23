<script setup lang="ts">
import { computed, reactive, watch } from 'vue';
import { libraryApi } from '@/api';
import type { LibraryEntry, ListStatus, Visibility } from '@/api/types';
import { useAction } from '@/composables/useAsync';
import { pad, statusLabel } from '@/lib/format';
import AppDialog from '@/components/ui/AppDialog.vue';
import AudienceSelect from '@/components/ui/AudienceSelect.vue';
import EditorFooter from '@/components/ui/EditorFooter.vue';
import ReviewField from '@/components/ui/ReviewField.vue';
import ScoreField from '@/components/ui/ScoreField.vue';

const props = defineProps<{
  open: boolean;
  title: string;
  entry: LibraryEntry;
  statuses: ListStatus[];
  /** Audiências que o perfil permite. */
  audiences: Visibility[];
}>();
const emit = defineEmits<{ close: []; saved: [entry: LibraryEntry]; remove: [] }>();

const currentReview = computed(() => props.entry.reviews?.find((review) => review.is_current));
const form = reactive({
  status_id: '',
  score: '',
  review: '',
  spoiler: false,
  started_at: '',
  completed_at: '',
  visibility: undefined as Visibility | undefined,
});
// A data de conclusão só existe com o status Completo; sem ela, a API grava o dia de hoje.
const completedId = computed(() => props.statuses.find((s) => s.status === 'Completed')?.id);
const isCompleted = computed(
  () => !!completedId.value && form.status_id === String(completedId.value),
);
const today = () => {
  const now = new Date();
  return `${now.getFullYear()}-${pad(now.getMonth() + 1)}-${pad(now.getDate())}`;
};
const statusOptions = computed(() => [
  ...props.statuses.map((status) => ({
    value: String(status.id),
    label: statusLabel(status.status),
  })),
  { value: '', label: 'Sem status' },
]);

watch(
  () => props.open,
  (open) => {
    if (!open) return;
    form.status_id = props.entry.status_id ? String(props.entry.status_id) : '';
    form.score = props.entry.score != null ? String(props.entry.score) : '';
    form.review = currentReview.value?.review ?? '';
    form.spoiler = !!currentReview.value?.contains_spoilers;
    form.started_at = props.entry.started_at ?? '';
    form.completed_at = props.entry.completed_at ?? '';
    form.visibility = props.entry.visibility;
  },
  { immediate: true },
);

const save = useAction(async () => {
  const body: Record<string, unknown> = {
    status_id: form.status_id ? Number(form.status_id) : null,
    score: form.score === '' ? null : Number(form.score),
  };
  // A API versiona reviews: só envia quando o texto mudou, com o ID da versão atual.
  if (form.review.trim() !== (currentReview.value?.review ?? '')) {
    body.review = form.review.trim() || null;
    body.expected_review_id = currentReview.value?.id ?? null;
  }
  // O aviso vale para a versão atual: mudar só ele não cria versão nova da resenha.
  if (form.spoiler !== !!currentReview.value?.contains_spoilers) {
    body.review_contains_spoilers = form.spoiler;
  }
  // Datas só seguem quando mudaram, para não reescrever o que a API preencheu sozinha.
  if (form.started_at !== (props.entry.started_at ?? '')) body.started_at = form.started_at || null;
  if (isCompleted.value && form.completed_at !== (props.entry.completed_at ?? '')) {
    body.completed_at = form.completed_at || null;
  }
  // A resenha atual acompanha o anime: aberta para quem vê um, aberta para quem vê o outro.
  if (form.visibility !== props.entry.visibility) {
    body.visibility = body.review_visibility = form.visibility;
  }
  return (await libraryApi.update(props.entry.id, body)).data;
});

async function submit() {
  const entry = await save.run();
  if (entry) emit('saved', entry);
}

const errorOf = (field: string) => save.fields.value[field]?.[0];
</script>

<template>
  <AppDialog :open="open" :title="title" eyebrow="Sua anotação" @close="emit('close')">
    <form class="flex flex-col gap-7" novalidate @submit.prevent="submit">
      <div class="flex flex-col gap-2">
        <label for="entry-status" class="text-sm text-muted">Qual o seu progresso?</label>
        <select
          id="entry-status"
          v-model="form.status_id"
          class="field-quiet cursor-pointer dark:[&>option]:bg-canvas"
        >
          <option v-for="option in statusOptions" :key="option.value" :value="option.value">
            {{ option.label }}
          </option>
        </select>
        <p v-if="errorOf('status_id')" class="text-xs text-red-600 dark:text-red-400">
          {{ errorOf('status_id') }}
        </p>
      </div>

      <fieldset class="grid gap-4 sm:grid-cols-2">
        <legend class="sr-only">Quando você assistiu</legend>
        <div class="flex flex-col gap-2">
          <label for="entry-started" class="text-sm text-muted">Comecei em</label>
          <input
            id="entry-started"
            v-model="form.started_at"
            type="date"
            :max="today()"
            class="field-quiet"
          />
          <p v-if="errorOf('started_at')" class="text-xs text-red-600 dark:text-red-400">
            {{ errorOf('started_at') }}
          </p>
        </div>
        <div class="flex flex-col gap-2">
          <label for="entry-completed" class="text-sm text-muted">Terminei em</label>
          <input
            id="entry-completed"
            v-model="form.completed_at"
            type="date"
            :min="form.started_at || undefined"
            :max="today()"
            :disabled="!isCompleted"
            :aria-describedby="isCompleted ? undefined : 'entry-completed-hint'"
            class="field-quiet disabled:cursor-not-allowed disabled:opacity-50"
          />
          <p v-if="!isCompleted" id="entry-completed-hint" class="text-xs text-muted">
            Disponível com o status Completo.
          </p>
          <p v-else-if="errorOf('completed_at')" class="text-xs text-red-600 dark:text-red-400">
            {{ errorOf('completed_at') }}
          </p>
        </div>
      </fieldset>

      <ScoreField id="entry-score" v-model="form.score" :error="errorOf('score')" />

      <ReviewField
        id="entry-review"
        v-model="form.review"
        hint="Obrigatório para marcar como Completo."
        :error="errorOf('review')"
      />
      <label class="-mt-4 flex items-center gap-2 text-sm text-muted">
        <input
          id="entry-spoiler"
          v-model="form.spoiler"
          type="checkbox"
          class="size-4 accent-brand-600"
        />
        Contém spoiler — quem lê vê um aviso antes do texto
      </label>

      <AudienceSelect
        id="entry-audience"
        v-model="form.visibility"
        :allowed="audiences"
        hint="Vale para o anime e para a sua resenha dele."
        :error="errorOf('visibility')"
      />

      <EditorFooter
        :saving="save.pending.value"
        :error="save.error.value"
        remove-label="Remover da biblioteca"
        @cancel="emit('close')"
        @remove="emit('remove')"
      />
    </form>
  </AppDialog>
</template>
