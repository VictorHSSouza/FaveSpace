<script setup lang="ts">
withDefaults(defineProps<{ count?: number; itemClass?: string }>(), {
  count: 6,
  itemClass: 'aspect-2/3',
});
</script>

<template>
  <div class="cover-grid">
    <div v-for="n in count" :key="n" class="animate-pulse rounded-xl bg-hover" :class="itemClass" />
  </div>
</template>
