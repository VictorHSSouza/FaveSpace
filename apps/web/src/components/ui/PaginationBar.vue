<script setup lang="ts">
import AppButton from './AppButton.vue';

import type { Page } from '../../types/shared';
defineProps<{ meta?: Page<unknown>['meta'] }>();
defineEmits<{ change: [page: number] }>();
</script>
<template>
  <nav
    v-if="meta && meta.last_page > 1"
    class="flex flex-wrap items-center justify-center gap-3 py-6 text-sm"
    aria-label="Paginação"
  >
    <AppButton :disabled="meta.current_page <= 1" @click="$emit('change', meta.current_page - 1)">
      Anterior</AppButton
    ><span>{{ meta.current_page }} de {{ meta.last_page }}</span
    ><AppButton
      :disabled="meta.current_page >= meta.last_page"
      @click="$emit('change', meta.current_page + 1)"
    >
      Próxima
    </AppButton>
  </nav>
</template>
