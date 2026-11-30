<script setup lang="ts">
import type { Review, ReviewKind } from '../../features/reviews/types';
withDefaults(defineProps<{ review?: Review; kind?: ReviewKind; hideLink?: boolean }>(), {
  kind: 'franchise',
});
</script>
<template>
  <div v-if="review" class="flex flex-col gap-4">
    <p class="text-sm leading-relaxed wrap-anywhere whitespace-pre-wrap">{{ review.review }}</p>
    <RouterLink
      v-if="!hideLink"
      :to="`/reviews/${kind}/${review.id}`"
      class="w-fit text-sm font-medium text-accent hover:underline"
      >Ver review · versão {{ review.version_number }}</RouterLink
    >
  </div>
  <p v-else class="text-sm text-muted">Nenhuma resenha disponível para você.</p>
</template>
