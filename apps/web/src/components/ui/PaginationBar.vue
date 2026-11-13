<script setup lang="ts">
import type { Page } from '../../types/api';
defineProps<{ meta?: Page<unknown>['meta'] }>();
defineEmits<{ change: [page: number] }>();
</script>
<template>
  <nav v-if="meta && meta.last_page > 1" class="pagination" aria-label="Paginação">
    <button :disabled="meta.current_page <= 1" @click="$emit('change', meta.current_page - 1)">
      Anterior</button
    ><span>{{ meta.current_page }} de {{ meta.last_page }}</span
    ><button
      :disabled="meta.current_page >= meta.last_page"
      @click="$emit('change', meta.current_page + 1)"
    >
      Próxima
    </button>
  </nav>
</template>
