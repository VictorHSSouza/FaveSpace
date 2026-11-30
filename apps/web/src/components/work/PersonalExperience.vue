<script setup lang="ts">
import type { PersonalTier } from '../../features/tiers/types';
import TierBadge from '../../features/tiers/TierBadge.vue';
import LibraryScore from '../../features/lists/LibraryScore.vue';
import LibraryStatus from '../../features/lists/LibraryStatus.vue';
withDefaults(
  defineProps<{
    title?: string;
    score: number | null;
    status?: string | null;
    progress?: number | null;
    total?: number;
    tier?: PersonalTier | null;
  }>(),
  { title: 'Minha experiência' },
);
</script>
<template>
  <section class="rounded-xl border border-line bg-linear-to-br from-subtle to-selected p-5 sm:p-6">
    <div class="mb-6 flex flex-wrap items-center justify-between gap-3">
      <h2 class="text-xl font-semibold">{{ title }}</h2>
      <slot />
    </div>
    <dl class="grid grid-cols-2 gap-6 sm:grid-cols-4">
      <div>
        <dt class="mb-3 text-xs text-muted">Nota pessoal</dt>
        <dd><LibraryScore :value="score" prominent /></dd>
      </div>
      <div>
        <dt class="mb-3 text-xs text-muted">Status</dt>
        <dd><LibraryStatus :status="status" /></dd>
      </div>
      <div>
        <dt class="mb-3 text-xs text-muted">Meu tier</dt>
        <dd><TierBadge :tier="tier" /></dd>
      </div>
      <div v-if="progress != null">
        <dt class="mb-3 text-xs text-muted">Progresso</dt>
        <dd class="text-sm font-medium">
          {{ progress }}<span v-if="total != null"> / {{ total }}</span> episódios
        </dd>
      </div>
    </dl>
  </section>
</template>
