<script setup lang="ts">
import { computed, reactive, ref, watch } from 'vue';
import { ApiError, errorMessage } from '@/lib/http';
import { libraryApi } from '@/api';
import type { LibraryEntry, ListStatus } from '@/api/types';
import { useAction } from '@/composables/useAsync';
import { statusLabel } from '@/lib/format';
import AppDialog from '@/components/ui/AppDialog.vue';
import BaseButton from '@/components/ui/BaseButton.vue';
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

function snapshot(entry: LibraryEntry) {
  const review = entry.reviews?.find((item) => item.is_current);
  return {
    status_id: entry.status_id?.toString() ?? '',
    score: entry.score?.toString() ?? '',
    review: review?.review ?? '',
    reviewId: review?.id ?? null,
  };
}
const baseline = ref(snapshot(props.entry));
const form = reactive({ ...baseline.value });
const conflict = ref(false);
const latest = ref<ReturnType<typeof snapshot>>();
const reloading = ref(false);
const reloadError = ref('');

const statusOptions = computed(() => [
  ...props.statuses.map((status) => ({
    value: String(status.id),
    label: statusLabel(status.status),
  })),
  { value: '', label: 'Sem status' },
]);

const fields = ['status_id', 'score', 'review'] as const;
function changed(field: (typeof fields)[number]) {
  return String(form[field]).trim() !== String(baseline.value[field]).trim();
}

const body = computed(() => {
  const patch: Record<string, unknown> = {};
  if (changed('status_id')) patch.status_id = form.status_id === '' ? null : Number(form.status_id);
  if (changed('score')) patch.score = form.score === '' ? null : Number(form.score);
  if (changed('review') && form.review.trim()) {
    patch.review = form.review.trim();
    patch.expected_review_id = baseline.value.reviewId;
  }
  return patch;
});
const canSave = computed(() => !conflict.value && Object.keys(body.value).length > 0);

async function reloadConflict() {
  if (reloading.value) return;
  reloading.value = true;
  reloadError.value = '';
  try {
    latest.value = snapshot(await libraryApi.show(props.entry.id));
  } catch (reason) {
    reloadError.value = errorMessage(reason);
  } finally {
    reloading.value = false;
  }
}

function confirmConflict() {
  if (!latest.value) return;
  for (const field of fields) {
    if (!changed(field)) form[field] = latest.value[field];
  }
  baseline.value = latest.value;
  conflict.value = false;
  save.error.value = '';
}

const save = useAction(async () => {
  try {
    return (await libraryApi.update(props.entry.id, body.value)).data;
  } catch (reason) {
    if (!(reason instanceof ApiError) || reason.status !== 409) throw reason;
    conflict.value = true;
    latest.value = undefined;
    await reloadConflict();
  }
});

watch(
  () => props.open,
  (open) => {
    if (!open) return;
    baseline.value = snapshot(props.entry);
    Object.assign(form, baseline.value);
    conflict.value = false;
    latest.value = undefined;
    reloadError.value = '';
    save.error.value = '';
    save.fields.value = {};
  },
  { immediate: true },
);

async function submit() {
  if (!canSave.value || save.pending.value) return;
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
        :hint="
          baseline.review && !form.review.trim()
            ? 'Para excluir a resenha, use Excluir resenha na aba Minha resenha.'
            : 'Obrigatório para marcar como Completo.'
        "
        :error="errorOf('review')"
      />

      <div v-if="conflict" class="flex flex-col items-start gap-2 text-sm">
        <p role="status">
          A resenha mudou em outra sessão. Compare a versão atual antes de salvar.
        </p>
        <p v-if="reloading">Carregando a versão atual…</p>
        <template v-else-if="latest">
          <p class="whitespace-pre-wrap">{{ latest.review || 'Sem resenha atual.' }}</p>
          <BaseButton variant="outline" @click="confirmConflict">Revisei a versão atual</BaseButton>
        </template>
        <template v-else>
          <p>{{ reloadError }}</p>
          <BaseButton variant="outline" @click="reloadConflict">Tentar novamente</BaseButton>
        </template>
      </div>

      <EditorFooter
        :save-disabled="!canSave"
        :saving="save.pending.value"
        :error="save.error.value"
        remove-label="Remover da biblioteca"
        @cancel="emit('close')"
        @remove="emit('remove')"
      />
    </form>
  </AppDialog>
</template>
