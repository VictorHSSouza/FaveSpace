<script setup lang="ts">
import type { EntryView } from '@/lib/library';
import CoverImage from '@/components/ui/CoverImage.vue';
import ScoreBadge from '@/components/ui/ScoreBadge.vue';
import TierBadge from '@/components/ui/TierBadge.vue';
import SpoilerGuard from '@/components/ui/SpoilerGuard.vue';
import EntryLink from './EntryLink.vue';

defineProps<{ entry: EntryView; position?: number }>();
</script>

<template>
  <li
    class="relative isolate flex flex-col gap-4 rounded-xl border border-line surface-gradient p-4 transition-colors duration-200 hover:border-brand-strong has-[[aria-expanded=true]]:z-40"
  >
    <EntryLink :to="entry.to" :title="entry.title" />
    <div class="flex items-start gap-4">
      <CoverImage :src="entry.image" :alt="entry.title" class="h-30 w-20 shrink-0 rounded-lg" />
      <div class="flex min-w-0 flex-1 flex-col gap-2">
        <p class="text-xs text-muted">{{ entry.meta }}</p>
        <h3 class="text-xl font-bold text-ink-strong">{{ entry.title }}</h3>
        <p class="flex items-center gap-3">
          <ScoreBadge :score="entry.score" />
          <TierBadge :tier="entry.tier" prefix class="text-xs" />
        </p>
        <SpoilerGuard
          :spoiler="entry.reviewSpoiler"
          :owner-id="entry.ownerId"
          :franchise-id="entry.review ? entry.franchiseId : null"
        >
          <p class="line-clamp-3 text-sm break-words text-slate-600 italic dark:text-gray-300">
            {{ entry.review || 'Nenhuma resenha publicada.' }}
          </p>
        </SpoilerGuard>
      </div>
    </div>
    <div
      class="flex items-center justify-between gap-4 border-t border-line pt-3 text-xs text-muted"
    >
      <span>Adicionado em {{ entry.addedAt }}</span>
      <span class="flex items-center gap-4">
        <span
          v-if="entry.favorite"
          class="text-lg text-red-600 dark:text-red-500"
          aria-label="Favorito"
          >♥</span
        >
        <slot name="actions" />
      </span>
    </div>
  </li>
</template>
