<script setup lang="ts">
import { computed, reactive, watch } from 'vue';
import { libraryApi } from '@/api';
import type { ListStatus, SeasonEntry, Visibility } from '@/api/types';
import { useAction } from '@/composables/useAsync';
import { pad, statusLabel } from '@/lib/format';
import AppDialog from '@/components/ui/AppDialog.vue';
import AudienceSelect from '@/components/ui/AudienceSelect.vue';
import EditorFooter from '@/components/ui/EditorFooter.vue';
import ReviewField from '@/components/ui/ReviewField.vue';
import ScoreField from '@/components/ui/ScoreField.vue';

/**
 * Anotação de uma temporada, filme ou especial da franquia: status, episódios vistos,
 * conclusão, nota e resenha próprios. `locked`: a franquia está concluída, e a API não deixa a
 * temporada sair de Completo.
 */
const props = defineProps<{
  open: boolean;
  title: string;
  listId: number;
  season: SeasonEntry;
  statuses: ListStatus[];
  locked?: boolean;
  /** Audiências que o perfil permite. */
  audiences: Visibility[];
  /** Audiência do anime: a de uma resenha nova desta parte. */
  listVisibility: Visibility;
}>();
const emit = defineEmits<{ close: []; saved: [season: SeasonEntry] }>();

const currentReview = computed(() => props.season.reviews?.find((review) => review.is_current));
const form = reactive({
  status_id: '',
  progress: '',
  completed_at: '',
  score: '',
  review: '',
  spoiler: false,
  visibility: undefined as Visibility | undefined,
});
const savedAudience = computed(() => currentReview.value?.visibility ?? props.listVisibility);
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
const episodes = computed(() => props.season.anime.episodes ?? undefined);

watch(
  () => props.open,
  (open) => {
    if (!open) return;
    form.status_id = props.season.status_id ? String(props.season.status_id) : '';
    form.progress = props.season.progress != null ? String(props.season.progress) : '';
    form.completed_at = props.season.completed_at ?? '';
    form.score = props.season.score != null ? String(props.season.score) : '';
    form.review = currentReview.value?.review ?? '';
    form.spoiler = !!currentReview.value?.contains_spoilers;
    form.visibility = savedAudience.value;
  },
  { immediate: true },
);

const save = useAction(async () => {
  const body: Record<string, unknown> = {
    progress: form.progress === '' ? null : Number(form.progress),
    score: form.score === '' ? null : Number(form.score),
  };
  if (!props.locked) body.status_id = form.status_id ? Number(form.status_id) : null;
  // Mesmas regras do editor da franquia: resenha só quando mudou, com o ID da versão atual.
  if (form.review.trim() !== (currentReview.value?.review ?? '')) {
    body.review = form.review.trim() || null;
    body.expected_review_id = currentReview.value?.id ?? null;
  }
  if (form.spoiler !== !!currentReview.value?.contains_spoilers) {
    body.review_contains_spoilers = form.spoiler;
  }
  if (isCompleted.value && form.completed_at !== (props.season.completed_at ?? '')) {
    body.completed_at = form.completed_at || null;
  }
  if (form.visibility !== savedAudience.value) body.review_visibility = form.visibility;
  return (await libraryApi.updateSeason(props.listId, props.season.id, body)).data;
});

async function submit() {
  const season = await save.run();
  if (season) emit('saved', season);
}

const errorOf = (field: string) => save.fields.value[field]?.[0];
</script>

<template>
  <AppDialog :open="open" :title="title" eyebrow="Anotação desta parte" @close="emit('close')">
    <form class="flex flex-col gap-7" novalidate @submit.prevent="submit">
      <div class="grid gap-4 sm:grid-cols-2">
        <div class="flex flex-col gap-2">
          <label for="season-status" class="text-sm text-muted">Qual o seu progresso?</label>
          <select
            id="season-status"
            v-model="form.status_id"
            class="field-quiet cursor-pointer disabled:cursor-not-allowed disabled:opacity-50 dark:[&>option]:bg-canvas"
            :disabled="locked"
            :aria-describedby="locked ? 'season-status-hint' : undefined"
          >
            <option v-for="option in statusOptions" :key="option.value" :value="option.value">
              {{ option.label }}
            </option>
          </select>
          <p v-if="locked" id="season-status-hint" class="text-xs text-muted">
            O anime está concluído, então esta parte também fica concluída.
          </p>
          <p v-else-if="errorOf('status_id')" class="text-xs text-red-600 dark:text-red-400">
            {{ errorOf('status_id') }}
          </p>
        </div>
        <div class="flex flex-col gap-2">
          <label for="season-progress" class="text-sm text-muted">
            Episódios vistos<span v-if="episodes"> (de {{ episodes }})</span>
          </label>
          <input
            id="season-progress"
            v-model="form.progress"
            type="number"
            inputmode="numeric"
            min="0"
            :max="episodes"
            class="field-quiet"
          />
          <p v-if="errorOf('progress')" class="text-xs text-red-600 dark:text-red-400">
            {{ errorOf('progress') }}
          </p>
        </div>
      </div>

      <div class="flex flex-col gap-2">
        <label for="season-completed" class="text-sm text-muted">Terminei em</label>
        <input
          id="season-completed"
          v-model="form.completed_at"
          type="date"
          :max="today()"
          :disabled="!isCompleted"
          :aria-describedby="isCompleted ? undefined : 'season-completed-hint'"
          class="field-quiet disabled:cursor-not-allowed disabled:opacity-50 sm:max-w-xs"
        />
        <p v-if="!isCompleted" id="season-completed-hint" class="text-xs text-muted">
          Disponível com o status Completo.
        </p>
        <p v-else-if="errorOf('completed_at')" class="text-xs text-red-600 dark:text-red-400">
          {{ errorOf('completed_at') }}
        </p>
      </div>

      <ScoreField id="season-score" v-model="form.score" :error="errorOf('score')" />

      <ReviewField id="season-review" v-model="form.review" :error="errorOf('review')" />
      <label class="-mt-4 flex items-center gap-2 text-sm text-muted">
        <input
          id="season-spoiler"
          v-model="form.spoiler"
          type="checkbox"
          class="size-4 accent-brand-600"
        />
        Contém spoiler — quem lê vê um aviso antes do texto
      </label>

      <AudienceSelect
        id="season-audience"
        v-model="form.visibility"
        :allowed="audiences"
        label="Privacidade desta resenha"
        hint="Só aparece para quem também vê o anime na sua biblioteca."
        :error="errorOf('review_visibility')"
      />

      <EditorFooter
        :saving="save.pending.value"
        :error="save.error.value"
        @cancel="emit('close')"
      />
    </form>
  </AppDialog>
</template>
