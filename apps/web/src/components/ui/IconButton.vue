<script setup lang="ts">
import AppIcon from './AppIcon.vue';
import type { IconName } from './icons';

defineProps<{ icon: IconName; label: string; pressed?: boolean }>();
</script>

<template>
  <button
    type="button"
    class="rounded-lg p-2 text-ink focus-ring transition-colors hover:bg-hover"
    :aria-label="label"
    :title="label"
    :aria-pressed="pressed"
  >
    <slot><AppIcon :name="icon" /></slot>
  </button>
</template>
