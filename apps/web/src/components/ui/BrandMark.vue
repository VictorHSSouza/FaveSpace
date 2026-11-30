<script setup lang="ts">
defineProps<{ compact?: boolean }>();
</script>
<template>
  <RouterLink
    to="/inicio"
    aria-label="FaveSpace, início"
    class="inline-flex shrink-0 items-center text-2xl font-bold tracking-[-1px] text-ink"
  >
    {{ compact ? 'f' : 'favespace' }}<span class="text-accent">.</span>
  </RouterLink>
</template>
