<script setup lang="ts">
import type { Tier } from '@/api/types';
import { formatScore } from '@/lib/format';
import TierBadge from './TierBadge.vue';

withDefaults(
  defineProps<{
    score?: number | null;
    tier?: (Pick<Tier, 'name' | 'rank' | 'color'> & Partial<Pick<Tier, 'minimum_score'>>) | null;
    scoreLabel?: string;
  }>(),
  {
    scoreLabel: 'Sua nota',
  },
);
</script>

<!-- Registro pessoal em uma linha, como numa ficha: nota, tier e o que vier no slot (status…). -->
<template>
  <dl
    class="flex flex-wrap items-baseline gap-x-24 gap-y-3 border-y border-line px-4 py-4 text-sm [&_dt]:text-muted [&>div]:flex [&>div]:items-baseline [&>div]:gap-2"
  >
    <div>
      <dt>{{ scoreLabel }}</dt>
      <dd class="text-2xl font-bold text-accent tabular-nums">
        <template v-if="score != null">★ {{ formatScore(score) }}</template>
        <span v-else class="text-base font-normal text-muted">Sem nota</span>
      </dd>
    </div>
    <div>
      <dt>Tier</dt>
      <dd class="text-2xl">
        <TierBadge v-if="tier" :tier="tier" />
        <span v-else class="text-muted">–</span>
      </dd>
    </div>
    <slot />
  </dl>
</template>
