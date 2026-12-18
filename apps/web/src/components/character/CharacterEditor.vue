<script setup lang="ts">
import { computed, reactive, watch } from 'vue';
import { characterApi } from '@/api';
import type { CharacterEntry } from '@/api/types';
import { useAction } from '@/composables/useAsync';
import AppDialog from '@/components/ui/AppDialog.vue';
import EditorFooter from '@/components/ui/EditorFooter.vue';
import ReviewField from '@/components/ui/ReviewField.vue';
import ScoreField from '@/components/ui/ScoreField.vue';

const props = defineProps<{
  open: boolean;
  title: string;
  characterId: number;
  /** Entrada atual na coleção; `null` para adicionar o personagem. */
  entry: CharacterEntry | null;
}>();
const emit = defineEmits<{ close: []; saved: [entry: CharacterEntry]; remove: [] }>();

const currentReview = computed(() => props.entry?.reviews?.find((review) => review.is_current));
const form = reactive({ score: '', review: '', spoiler: false });

watch(
  () => props.open,
  (open) => {
    if (!open) return;
    form.score = props.entry?.score != null ? String(props.entry.score) : '';
    form.review = currentReview.value?.review ?? '';
    form.spoiler = !!currentReview.value?.contains_spoilers;
  },
  { immediate: true },
);

const save = useAction(async () => {
  const body: Record<string, unknown> = { score: form.score === '' ? null : Number(form.score) };
  if (!props.entry) body.character_id = props.characterId;
  // Versionamento das resenhas: ao trocar o texto, envia o ID da versão atual. Diferente
  // dos animes, a API de personagens exige o campo também ao criar (com `null`).
  if (form.review.trim() !== (currentReview.value?.review ?? '')) {
    body.review = form.review.trim() || null;
    body.expected_review_id = currentReview.value?.id ?? null;
  }
  // O aviso vale para a versão atual: mudar só ele não cria versão nova da resenha.
  if (form.spoiler !== !!currentReview.value?.contains_spoilers) {
    body.review_contains_spoilers = form.spoiler;
  }
  return (await characterApi.save(body, props.entry?.id)).data;
});

async function submit() {
  const entry = await save.run();
  if (entry) emit('saved', entry);
}

const errorOf = (field: string) => save.fields.value[field]?.[0];
</script>

<template>
  <AppDialog
    :open="open"
    :title="title"
    :eyebrow="entry ? 'Sua anotação' : 'Adicionar aos meus personagens'"
    @close="emit('close')"
  >
    <form class="flex flex-col gap-7" novalidate @submit.prevent="submit">
      <ScoreField id="character-score" v-model="form.score" :error="errorOf('score')" />
      <ReviewField
        id="character-review"
        v-model="form.review"
        label="O que você acha dele(a)"
        placeholder="Uma cena, uma fala, por que esse personagem ficou com você…"
        :error="errorOf('review')"
      />
      <label class="-mt-4 flex items-center gap-2 text-sm text-muted">
        <input
          id="character-spoiler"
          v-model="form.spoiler"
          type="checkbox"
          class="size-4 accent-brand-600"
        />
        Contém spoiler — quem lê vê um aviso antes do texto
      </label>
      <EditorFooter
        :saving="save.pending.value"
        :error="save.error.value"
        :remove-label="entry ? 'Remover dos meus personagens' : undefined"
        @cancel="emit('close')"
        @remove="emit('remove')"
      />
    </form>
  </AppDialog>
</template>
