<script setup lang="ts">
import { icons, type IconName } from './icons';

withDefaults(defineProps<{ name: IconName; solid?: boolean }>(), { solid: false });
</script>

<template>
  <svg
    class="size-6 shrink-0"
    viewBox="0 0 24 24"
    :fill="solid ? 'currentColor' : 'none'"
    stroke="currentColor"
    :stroke-width="solid ? 0 : 1.5"
    stroke-linecap="round"
    stroke-linejoin="round"
    aria-hidden="true"
  >
    <path :d="icons[name]" />
  </svg>
</template>
