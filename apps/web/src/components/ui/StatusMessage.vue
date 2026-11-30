<script setup lang="ts">
withDefaults(defineProps<{ tone?: 'info' | 'error' }>(), { tone: 'info' });
</script>
<template>
  <p
    class="my-3 rounded-lg bg-selected p-4 text-sm text-accent"
    :class="{ 'text-danger': tone === 'error' }"
    :role="tone === 'error' ? 'alert' : 'status'"
  >
    <slot />
  </p>
</template>
