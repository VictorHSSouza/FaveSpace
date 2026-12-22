<script setup lang="ts">
import AppIcon from './AppIcon.vue';

defineProps<{ active: boolean; subject: 'anime' | 'personagem'; disabled?: boolean }>();
</script>

<!-- Coração das páginas de anime e de personagem. -->
<template>
  <button
    type="button"
    class="rounded-lg border border-line p-3 text-red-500 focus-ring transition-colors hover:bg-red-500/10 disabled:opacity-50"
    :aria-label="active ? 'Remover dos favoritos' : `Favoritar ${subject}`"
    :aria-pressed="active"
    :disabled="disabled"
  >
    <AppIcon name="heart" class="size-5" :solid="active" />
  </button>
</template>
