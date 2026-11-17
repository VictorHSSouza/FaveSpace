<script setup lang="ts">
import { statusLabel } from '../../lib/format';
defineProps<{ status?: string | null }>();
</script>
<template>
  <span
    class="library-status inline-block w-fit max-w-full rounded-md border px-2 py-[5px] text-[10px] leading-normal @[661px]/library:text-[11px]"
    :class="
      ['Watching', 'Completed'].includes(status ?? '')
        ? 'border-accent/25 bg-selected text-accent'
        : 'border-line text-muted'
    "
    >{{ statusLabel(status) }}</span
  >
</template>
