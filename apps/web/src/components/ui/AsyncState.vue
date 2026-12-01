<script setup lang="ts">
import BaseButton from './BaseButton.vue';

defineProps<{ loading?: boolean; error?: string; empty?: boolean; emptyText?: string }>();
defineEmits<{ retry: [] }>();
</script>

<!-- Estados padronizados de carregamento, erro e vazio. -->
<template>
  <div
    v-if="error"
    class="flex flex-col items-start gap-3 rounded-xl border border-red-500/30 bg-red-500/5 p-5 text-sm"
    role="alert"
  >
    <p class="text-red-700 dark:text-red-300">{{ error }}</p>
    <BaseButton size="sm" variant="outline" @click="$emit('retry')">Tentar novamente</BaseButton>
  </div>
  <div v-else-if="loading" aria-busy="true" aria-live="polite">
    <slot name="loading">
      <div class="flex items-center gap-3 py-8 text-sm text-muted">
        <span
          class="size-4 animate-spin rounded-full border-2 border-current border-t-transparent"
        />
        Carregando…
      </div>
    </slot>
  </div>
  <div
    v-else-if="empty"
    class="rounded-xl border border-dashed border-line p-8 text-center text-sm text-muted"
  >
    <slot name="empty">{{ emptyText ?? 'Nada por aqui ainda.' }}</slot>
  </div>
  <slot v-else />
</template>
