<script setup lang="ts">
import CoverImage from '@/components/ui/CoverImage.vue';
import ScoreBadge from '@/components/ui/ScoreBadge.vue';

defineProps<{
  name: string;
  subtitle?: string | null;
  image?: string | null;
  score?: number | null;
}>();
</script>

<template>
  <article class="grid lift grid-cols-[minmax(0,1fr)_auto] items-center gap-4 card px-3 py-2">
    <div class="flex min-w-0 items-center gap-4">
      <CoverImage :src="image" :alt="name" class="h-20 w-12 shrink-0 rounded-sm text-sm" />
      <div class="min-w-0">
        <p class="truncate text-base font-bold">{{ name }}</p>
        <p v-if="subtitle" class="truncate text-xs text-muted">{{ subtitle }}</p>
      </div>
    </div>
    <ScoreBadge v-if="score != null" :score="score" class="font-bold" />
  </article>
</template>
