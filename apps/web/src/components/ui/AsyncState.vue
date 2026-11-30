<script setup lang="ts">
import { watch } from 'vue';
import { useCooldown } from '../../lib/cooldown';
import AppButton from './AppButton.vue';

import { message } from '../../lib/http';
const props = defineProps<{
  loading?: boolean;
  error?: unknown;
  empty?: boolean;
  emptyTitle?: string;
}>();
const { remaining, apply } = useCooldown();
watch(() => props.error, apply, { immediate: true });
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
    <AppButton :disabled="remaining > 0" @click="$emit('retry')" variant="ghost">{{
      remaining ? `Tentar em ${remaining}s` : 'Tentar novamente'
    }}</AppButton>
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
