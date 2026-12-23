<script setup lang="ts">
import { reactive, watch } from 'vue';
import { collectionApi, privacyApi } from '@/api';
import type { CollectionCard, Visibility } from '@/api/types';
import { useAction, useAsync } from '@/composables/useAsync';
import { audiences } from '@/lib/format';
import AppDialog from '@/components/ui/AppDialog.vue';
import BaseButton from '@/components/ui/BaseButton.vue';
import FormAlert from '@/components/ui/FormAlert.vue';

const props = defineProps<{
  open: boolean;
  /** Editar esta coleção; sem ela, cria uma nova. */
  collection?: CollectionCard | null;
  /** Tipo já escolhido (ao criar a partir de um anime ou personagem). */
  kind?: CollectionCard['kind'];
}>();
const emit = defineEmits<{ close: []; saved: [collection: CollectionCard] }>();

// As audiências possíveis dependem do perfil (público ou privado). Só carrega ao abrir: a janela
// fica montada, fechada, em várias páginas.
const privacy = useAsync((signal) => privacyApi.get(signal), { immediate: false });
const form = reactive({
  title: '',
  description: '',
  kind: 'anime' as CollectionCard['kind'],
  visibility: undefined as Visibility | undefined,
});
watch(
  () => props.open,
  (open) => {
    if (!open) return;
    void privacy.reload();
    Object.assign(form, {
      title: props.collection?.title ?? '',
      description: props.collection?.description ?? '',
      kind: props.collection?.kind ?? props.kind ?? 'anime',
      visibility: props.collection?.visibility,
    });
  },
);

const save = useAction(() => {
  const body = {
    title: form.title.trim(),
    description: form.description.trim() || null,
    ...(form.visibility && { visibility: form.visibility }),
  };
  return props.collection
    ? collectionApi.update(props.collection.id, body)
    : collectionApi.create({ ...body, kind: form.kind });
});
async function submit() {
  const saved = await save.run();
  if (saved) emit('saved', saved);
}
</script>

<!-- Criar ou editar uma coleção: título, descrição, tipo (só ao criar) e quem vê. -->
<template>
  <AppDialog
    :open="open"
    :title="collection ? 'Editar coleção' : 'Nova coleção'"
    eyebrow="Coleções"
    @close="emit('close')"
  >
    <form class="flex flex-col gap-4" @submit.prevent="submit">
      <FormAlert v-if="save.error.value && !Object.keys(save.fields.value).length">
        {{ save.error.value }}
      </FormAlert>
      <label class="flex flex-col gap-2 text-sm">
        <span class="font-semibold">Título</span>
        <input
          v-model="form.title"
          required
          minlength="3"
          maxlength="120"
          class="rounded-lg border-2 border-line bg-canvas p-3 focus-ring"
          placeholder="Ex.: Animes para chorar"
        />
        <span v-if="save.fields.value.title" class="text-xs text-red-600 dark:text-red-400">
          {{ save.fields.value.title[0] }}
        </span>
      </label>
      <label class="flex flex-col gap-2 text-sm">
        <span class="font-semibold">Descrição <span class="text-muted">(opcional)</span></span>
        <textarea
          v-model="form.description"
          rows="2"
          maxlength="500"
          class="rounded-lg border-2 border-line bg-canvas p-3 focus-ring"
          placeholder="O que une os itens desta lista?"
        />
      </label>
      <fieldset v-if="!collection" class="flex flex-col gap-2 text-sm">
        <legend class="mb-2 font-semibold">A coleção é de</legend>
        <div class="grid grid-cols-2 gap-2">
          <label
            v-for="option in [
              { value: 'anime', label: 'Animes' },
              { value: 'character', label: 'Personagens' },
            ] as const"
            :key="option.value"
            class="flex cursor-pointer items-center gap-2 rounded-xl border-2 border-line p-3 hover:bg-hover has-checked:border-brand-strong has-checked:bg-brand/10"
          >
            <input
              v-model="form.kind"
              type="radio"
              :value="option.value"
              class="accent-brand-600"
            />
            {{ option.label }}
          </label>
        </div>
      </fieldset>
      <label class="flex flex-col gap-2 text-sm">
        <span class="font-semibold">Quem vê</span>
        <select
          v-model="form.visibility"
          class="rounded-lg border-2 border-line bg-canvas p-3 focus-ring"
        >
          <option :value="undefined">Padrão do seu perfil</option>
          <option
            v-for="value in privacy.data.value?.allowed_visibilities ?? []"
            :key="value"
            :value="value"
          >
            {{ audiences[value].label }}
          </option>
        </select>
      </label>
      <div class="flex justify-end gap-2">
        <BaseButton variant="ghost" @click="emit('close')">Cancelar</BaseButton>
        <BaseButton
          type="submit"
          :loading="save.pending.value"
          :disabled="form.title.trim().length < 3"
        >
          {{ collection ? 'Salvar' : 'Criar coleção' }}
        </BaseButton>
      </div>
    </form>
  </AppDialog>
</template>
