<script setup lang="ts">
import type { EntryView } from '@/lib/library';
import { pad } from '@/lib/format';
import CoverImage from '@/components/ui/CoverImage.vue';
import ScoreBadge from '@/components/ui/ScoreBadge.vue';
import EntryLink from './EntryLink.vue';

/** Sem `position`, a linha fica sem número (entradas sem a data da ordenação). */
defineProps<{ entry: EntryView; position?: number }>();
</script>

<template>
  <li
    class="relative isolate flex items-center gap-4 rounded-md border-b border-line px-2 py-3 transition-colors duration-200 hover:bg-hover has-[[aria-expanded=true]]:z-40"
  >
    <EntryLink :to="entry.to" :title="entry.title" />
    <span class="w-6 shrink-0 text-sm text-muted">{{ position ? pad(position) : '–' }}</span>
    <CoverImage
      :src="entry.image"
      :alt="entry.title"
      class="h-18 w-12 shrink-0 rounded-md text-xs"
    />
    <div class="min-w-0 flex-1">
      <h3 class="truncate font-semibold text-ink-strong">{{ entry.title }}</h3>
      <p class="truncate text-xs text-muted">{{ entry.meta }}</p>
    </div>
    <span v-if="entry.favorite" class="text-red-500 max-sm:hidden" aria-label="Favorito">♥</span>
    <ScoreBadge :score="entry.score" />
    <slot name="actions" />
  </li>
</template>
