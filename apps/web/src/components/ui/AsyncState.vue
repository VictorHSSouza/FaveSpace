<script setup lang="ts">
import { message } from '../../lib/http';
defineProps<{
  loading?: boolean;
  error?: unknown;
  empty?: boolean;
  title?: string;
  description?: string;
}>();
defineEmits<{ retry: [] }>();
</script>
<template>
  <div v-if="loading" class="state" role="status">
    <span class="loader" />Buscando seu próximo favorito…
  </div>
  <div v-else-if="error" class="state" role="alert">
    <h3>Algo não saiu como esperado</h3>
    <p>{{ message(error) }}</p>
    <button class="button secondary" @click="$emit('retry')">Tentar novamente</button>
  </div>
  <div v-else-if="empty" class="state">
    <span class="empty-orbit">✧</span>
    <h3>{{ title || 'Ainda não há nada por aqui' }}</h3>
    <p>{{ description || 'Seus próximos favoritos vão ocupar este espaço.' }}</p>
    <slot name="action" />
  </div>
  <slot v-else />
</template>
