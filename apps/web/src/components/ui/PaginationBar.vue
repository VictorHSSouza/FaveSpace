<script setup lang="ts">
import AppIcon from './AppIcon.vue';

defineProps<{ page: number; lastPage: number }>();
defineEmits<{ change: [page: number] }>();
</script>

<template>
  <nav
    v-if="lastPage > 1"
    class="flex items-center justify-center gap-2 text-sm"
    aria-label="Paginação"
  >
    <button
      type="button"
      class="rounded-md border border-line p-2 focus-ring hover:bg-hover disabled:opacity-40"
      :disabled="page <= 1"
      aria-label="Página anterior"
      @click="$emit('change', page - 1)"
    >
      <AppIcon name="chevronLeft" class="size-4" />
    </button>
    <span class="px-3 text-muted">Página {{ page }} de {{ lastPage }}</span>
    <button
      type="button"
      class="rounded-md border border-line p-2 focus-ring hover:bg-hover disabled:opacity-40"
      :disabled="page >= lastPage"
      aria-label="Próxima página"
      @click="$emit('change', page + 1)"
    >
      <AppIcon name="chevronRight" class="size-4" />
    </button>
  </nav>
</template>
