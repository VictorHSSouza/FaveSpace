<script setup lang="ts">
defineProps<{ compact?: boolean }>();
</script>

<template>
  <RouterLink
    to="/"
    class="rounded-md font-bold tracking-tight text-ink-strong focus-ring"
    aria-label="FaveSpace — início"
  >
    {{ compact ? 'f' : 'favespace' }}<span class="text-lime-600 dark:text-brand">.</span>
  </RouterLink>
</template>
