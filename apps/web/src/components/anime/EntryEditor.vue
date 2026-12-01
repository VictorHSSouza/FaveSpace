<script setup lang="ts">
import { computed, reactive, watch } from 'vue';
import { libraryApi } from '@/api';
import type { LibraryEntry, ListStatus } from '@/api/types';
import { useAction } from '@/composables/useAsync';
import { formatScore, statusLabel } from '@/lib/format';
import AppDialog from '@/components/ui/AppDialog.vue';
import BaseButton from '@/components/ui/BaseButton.vue';

const props = defineProps<{
  open: boolean;
  title: string;
  entry: LibraryEntry;
  statuses: ListStatus[];
}>();
const emit = defineEmits<{ close: []; saved: [entry: LibraryEntry]; remove: [] }>();

const REVIEW_MAX = 1000;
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
          class="w-full cursor-pointer border-b border-line bg-transparent py-2 text-ink outline-none focus:border-brand-strong dark:[&>option]:bg-canvas"
        >
          <option v-for="option in statusOptions" :key="option.value" :value="option.value">
            {{ option.label }}
          </option>
        </select>
        <p v-if="errorOf('status_id')" class="text-xs text-red-600 dark:text-red-400">
          {{ errorOf('status_id') }}
        </p>
      </div>

      <div class="flex flex-col gap-2">
        <div class="flex items-baseline justify-between gap-4">
          <label for="entry-score" class="text-sm text-muted">Sua nota</label>
          <p class="tabular-nums">
            <span class="text-3xl font-bold text-ink-strong">{{
              form.score === '' ? '–' : formatScore(Number(form.score))
            }}</span>
            <span class="text-sm text-muted"> / 10</span>
          </p>
        </div>
        <input
          id="entry-score"
          v-model="form.score"
          type="range"
          min="0"
          max="10"
          step="0.1"
          class="w-full accent-lime-500"
          :class="form.score === '' && 'opacity-40'"
          :aria-valuetext="form.score === '' ? 'Sem nota' : `${form.score} de 10`"
        />
        <div class="flex justify-between text-xs text-muted">
          <span>0</span>
          <button
            v-if="form.score !== ''"
            type="button"
            class="underline-offset-4 hover:text-ink hover:underline"
            @click="form.score = ''"
          >
            tirar a nota
          </button>
          <span>10</span>
        </div>
        <p v-if="errorOf('score')" class="text-xs text-red-600 dark:text-red-400">
          {{ errorOf('score') }}
        </p>
      </div>

      <div class="flex flex-col gap-2">
        <label for="entry-review" class="text-sm text-muted">O que você achou</label>
        <textarea
          id="entry-review"
          v-model="form.review"
          rows="5"
          :maxlength="REVIEW_MAX"
          placeholder="Escreva do seu jeito: uma cena, um personagem, o que ficou na cabeça…"
          class="w-full resize-y border-b border-line bg-transparent pb-2 font-serif text-lg leading-relaxed text-ink outline-none placeholder:font-sans placeholder:text-sm placeholder:text-muted focus:border-brand-strong"
        />
        <div class="flex justify-between gap-4 text-xs text-muted">
          <span v-if="errorOf('review')" class="text-red-600 dark:text-red-400">
            {{ errorOf('review') }}
          </span>
          <span v-else>Obrigatório para marcar como Completo.</span>
          <span class="tabular-nums">{{ form.review.length }}/{{ REVIEW_MAX }}</span>
        </div>
      </div>

      <p v-if="save.error.value" class="text-sm text-red-600 dark:text-red-400" role="alert">
        {{ save.error.value }}
      </p>

      <div class="flex flex-wrap items-center justify-between gap-3">
        <button
          type="button"
          class="text-sm text-muted underline-offset-4 transition-colors hover:text-red-600 hover:underline dark:hover:text-red-400"
          @click="emit('remove')"
        >
          Remover da biblioteca
        </button>
        <div class="flex items-center gap-2">
          <BaseButton variant="ghost" @click="emit('close')">Cancelar</BaseButton>
          <BaseButton type="submit" :loading="save.pending.value">Salvar</BaseButton>
        </div>
      </div>
    </form>
  </AppDialog>
</template>
