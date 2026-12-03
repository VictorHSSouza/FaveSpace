<script setup lang="ts">
import { computed, reactive, watch } from 'vue';
import { libraryApi } from '@/api';
import type { LibraryEntry, ListStatus } from '@/api/types';
import { useAction } from '@/composables/useAsync';
import { statusLabel } from '@/lib/format';
import AppDialog from '@/components/ui/AppDialog.vue';
import EditorFooter from '@/components/ui/EditorFooter.vue';
import ReviewField from '@/components/ui/ReviewField.vue';
import ScoreField from '@/components/ui/ScoreField.vue';

const props = defineProps<{
  open: boolean;
  title: string;
  entry: LibraryEntry;
  statuses: ListStatus[];
}>();
const emit = defineEmits<{ close: []; saved: [entry: LibraryEntry]; remove: [] }>();

const currentReview = computed(() => props.entry.reviews?.find((review) => review.is_current));
const form = reactive({ status_id: '', score: '', review: '' });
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

      <ScoreField id="entry-score" v-model="form.score" :error="errorOf('score')" />

      <ReviewField
        id="entry-review"
        v-model="form.review"
        hint="Obrigatório para marcar como Completo."
        :error="errorOf('review')"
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
