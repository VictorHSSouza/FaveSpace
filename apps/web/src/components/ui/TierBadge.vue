<script setup lang="ts">
import type { Tier } from '@/api/types';
import { isCustomColor, isLastTier, tierTone } from '@/lib/format';

// Cor própria: o texto usa o hex dela; as da paleta têm tons para o tema claro e o escuro.
defineProps<{
  tier?: (Pick<Tier, 'name' | 'rank' | 'color'> & Partial<Pick<Tier, 'minimum_score'>>) | null;
  prefix?: boolean;
}>();
</script>

<template>
  <span
    v-if="tier"
    class="font-bold"
    :class="
      isCustomColor(tier.color) ? undefined : tierTone(tier.rank, tier.color, isLastTier(tier))
    "
    :style="isCustomColor(tier.color) ? { color: tier.color } : undefined"
  >
    {{ prefix ? `TIER ${tier.name}` : tier.name }}
  </span>
</template>
