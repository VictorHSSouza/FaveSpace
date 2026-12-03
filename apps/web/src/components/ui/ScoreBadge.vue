<script setup lang="ts">
import { formatScore } from '@/lib/format';

defineProps<{ score?: number | null }>();
</script>

<template>
  <span class="font-semibold whitespace-nowrap text-accent">★ {{ formatScore(score) }}</span>
</template>
