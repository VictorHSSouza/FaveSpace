<script setup lang="ts">
import BaseButton from './BaseButton.vue';

defineProps<{ saving?: boolean; saveDisabled?: boolean; removeLabel?: string; error?: string }>();
const emit = defineEmits<{ cancel: []; remove: [] }>();
</script>

<!-- Rodapé dos modais de edição: remover discreto à esquerda, cancelar e salvar à direita. -->
<template>
  <p v-if="error" class="text-sm text-red-600 dark:text-red-400" role="alert">{{ error }}</p>
  <div class="flex flex-wrap items-center justify-between gap-3">
    <button
      v-if="removeLabel"
      type="button"
      class="text-sm text-muted underline-offset-4 transition-colors hover:text-red-600 hover:underline dark:hover:text-red-400"
      @click="emit('remove')"
    >
      {{ removeLabel }}
    </button>
    <div class="ms-auto flex items-center gap-2">
      <BaseButton variant="ghost" @click="emit('cancel')">Cancelar</BaseButton>
      <BaseButton type="submit" :loading="saving" :disabled="saveDisabled">Salvar</BaseButton>
    </div>
  </div>
</template>
