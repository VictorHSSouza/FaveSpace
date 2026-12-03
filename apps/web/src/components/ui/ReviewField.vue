<script setup lang="ts">
withDefaults(
  defineProps<{
    id: string;
    label?: string;
    hint?: string;
    error?: string;
    max?: number;
    placeholder?: string;
  }>(),
  {
    label: 'O que você achou',
    max: 1000,
    placeholder: 'Escreva do seu jeito: uma cena, um personagem, o que ficou na cabeça…',
  },
);
const model = defineModel<string>({ required: true });
</script>

<!-- Texto livre (resenha, citação, bio) sem caixa: linha embaixo, serifa e contador. -->
<template>
  <div class="flex flex-col gap-2">
    <label :for="id" class="text-sm text-muted">{{ label }}</label>
    <textarea
      :id="id"
      v-model="model"
      rows="5"
      :maxlength="max"
      :placeholder="placeholder"
      class="min-h-[40px] field-quiet resize-y font-serif text-lg leading-relaxed placeholder:font-sans placeholder:text-sm"
    />
    <div class="flex justify-between gap-4 text-xs text-muted">
      <span v-if="error" class="text-red-600 dark:text-red-400">{{ error }}</span>
      <span v-else>{{ hint }}</span>
      <span class="tabular-nums">{{ model.length }}/{{ max }}</span>
    </div>
  </div>
</template>
