<script setup lang="ts">
import { statusLabel, statusText, statusTone } from '@/lib/format';

defineProps<{ status?: string | null }>();
</script>

<template>
  <span class="inline-flex items-center gap-2 font-semibold" :class="statusText(status)">
    <span class="size-2 rounded-full" :class="statusTone(status)" aria-hidden="true" />
    {{ statusLabel(status) }}
  </span>
</template>
