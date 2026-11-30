<script setup lang="ts">
defineProps<{ danger?: boolean }>();
</script>
<template>
  <button
    type="button"
    role="menuitem"
    class="flex min-h-11 w-full items-center gap-3 rounded-lg px-3 py-2 text-left text-sm hover:bg-selected focus-visible:bg-selected"
    :class="danger ? 'text-danger' : 'text-ink'"
  >
    <slot />
  </button>
</template>
