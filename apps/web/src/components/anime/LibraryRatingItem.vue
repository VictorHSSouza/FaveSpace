<script setup lang="ts">
import type { EntryView } from '@/lib/library';
import { formatScore, pad } from '@/lib/format';
import CoverImage from '@/components/ui/CoverImage.vue';
import TierBadge from '@/components/ui/TierBadge.vue';
import EntryLink from './EntryLink.vue';

/** Sem `position`, a linha fica sem número (entradas sem a data da ordenação). */
defineProps<{ entry: EntryView; position?: number }>();
</script>

<template>
  <li
    class="relative isolate flex lift items-stretch gap-4 card border has-[[aria-expanded=true]]:z-40"
  >
    <EntryLink :to="entry.to" :title="entry.title" />
    <CoverImage
      :src="entry.image"
      :alt="entry.title"
      class="w-20 shrink-0 rounded-s-[10px] sm:w-24"
    />
    <div class="flex min-w-0 flex-1 flex-col justify-center gap-2 py-4">
      <p class="text-xs text-muted">
        <template v-if="position">{{ pad(position) }} · </template>{{ entry.meta }}
      </p>
      <h3 class="text-lg font-bold text-ink-strong sm:text-xl">{{ entry.title }}</h3>
      <p v-if="entry.favorite" class="text-xs text-muted">
        <span class="text-red-600 dark:text-red-500">♥</span> Favorito
      </p>
    </div>
    <div class="flex shrink-0 flex-col items-center justify-center gap-1 px-3 py-4 sm:px-6">
      <template v-if="entry.score != null">
        <p class="text-2xl font-bold text-accent sm:text-4xl">
          {{ formatScore(entry.score) }}<span class="text-xs font-normal text-muted">/10</span>
        </p>
        <span class="text-xs text-muted">Minha nota</span>
      </template>
      <span v-else class="text-sm text-muted">Sem nota</span>
      <TierBadge :tier="entry.tier" prefix class="mt-2 text-xs" />
    </div>
    <div class="flex items-center pe-2"><slot name="actions" /></div>
  </li>
</template>
