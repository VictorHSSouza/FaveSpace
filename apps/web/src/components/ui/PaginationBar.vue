<script setup lang="ts">
defineProps<{ current: number; last: number; total?: number }>();
defineEmits<{ change: [page: number] }>();
</script>
<template>
  <nav v-if="last > 1" class="pagination" aria-label="Paginação">
    <button class="button secondary" :disabled="current <= 1" @click="$emit('change', current - 1)">
      Anterior</button
    ><span>{{ current }} de {{ last }}</span
    ><button
      class="button secondary"
      :disabled="current >= last"
      @click="$emit('change', current + 1)"
    >
      Próxima
    </button>
  </nav>
</template>
