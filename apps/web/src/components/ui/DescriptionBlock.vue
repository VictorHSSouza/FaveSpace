<script setup lang="ts">
import type { CatalogDescription } from '@/api/types';
import { descriptionBadge } from '@/lib/format';
import SpoilerGuard from './SpoilerGuard.vue';

/** Descrição do catálogo com o selo de origem; `empty` aparece quando não há texto. */
defineProps<{ description?: CatalogDescription | null; empty: string }>();
</script>

<template>
  <div v-if="description" class="flex flex-col gap-2">
    <SpoilerGuard :spoiler="description.has_spoilers">
      <p
        class="leading-relaxed whitespace-pre-line text-slate-600 dark:text-gray-300"
        :lang="description.language"
      >
        {{ description.text }}
      </p>
    </SpoilerGuard>
    <p class="text-xs text-muted">{{ descriptionBadge(description) }}</p>
  </div>
  <p v-else class="leading-relaxed text-slate-600 dark:text-gray-300">{{ empty }}</p>
</template>
