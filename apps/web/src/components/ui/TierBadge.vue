<script setup lang="ts">
import { tierTone } from '@/lib/format';

defineProps<{ tier?: string | null; prefix?: boolean }>();
</script>

<template>
  <span v-if="tier" class="font-bold" :class="tierTone(tier)">
    {{ prefix ? `TIER ${tier}` : tier }}
  </span>
</template>
