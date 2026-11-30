<script setup lang="ts">
import AppButton from './AppButton.vue';

import { message } from '../../lib/http';
defineProps<{ loading?: boolean; error?: unknown; empty?: boolean; emptyTitle?: string }>();
defineEmits<{ retry: [] }>();
</script>
<template>
  <div
    v-if="loading"
    class="flex flex-col items-center gap-4 py-12 text-center text-sm text-muted [&_a]:text-accent [&_strong]:text-ink"
    role="status"
  >
    Carregando…
  </div>
  <div
    v-else-if="error"
    class="flex flex-col items-center gap-4 py-12 text-center text-sm text-muted [&_a]:text-accent [&_strong]:text-ink"
    role="alert"
  >
    <p>{{ message(error) }}</p>
    <AppButton @click="$emit('retry')" variant="ghost">Tentar novamente</AppButton>
  </div>
  <div
    v-else-if="empty"
    class="flex flex-col items-center gap-4 py-12 text-center text-sm text-muted [&_a]:text-accent [&_strong]:text-ink"
  >
    <strong>{{ emptyTitle || 'Nada por aqui ainda' }}</strong
    ><slot name="empty" />
  </div>
  <slot v-else />
</template>
