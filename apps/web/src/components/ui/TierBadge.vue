<script setup lang="ts">
import type { Tier } from '@/api/types';
import { tierTone } from '@/lib/format';

defineProps<{ tier?: Pick<Tier, 'name' | 'rank' | 'color'> | null; prefix?: boolean }>();
</script>

<template>
  <span v-if="tier" class="font-bold" :class="tierTone(tier.rank, tier.color)">
    {{ prefix ? `TIER ${tier.name}` : tier.name }}
  </span>
</template>
