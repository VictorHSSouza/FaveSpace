<script setup lang="ts">
import type { PersonalTier } from './types';
defineProps<{ tier?: PersonalTier | null }>();
const colors = [
  'text-[light-dark(#b91c1c,#f87171)]',
  'text-[light-dark(#c2410c,#fb923c)]',
  'text-[light-dark(#854d0e,#facc15)]',
  'text-[light-dark(#15803d,#4ade80)]',
  'text-[light-dark(#1d4ed8,#60a5fa)]',
  'text-[light-dark(#7e22ce,#c084fc)]',
  'text-muted',
];
</script>
<template>
  <span
    class="inline-flex items-center rounded-md border border-line px-2 py-1 text-xs font-semibold"
    :class="tier ? colors[tier.rank] || 'text-muted' : 'text-muted'"
    >{{ tier ? `Tier ${tier.name}` : 'Sem tier' }}</span
  >
</template>
