<script setup lang="ts">
import { Star } from 'lucide-vue-next';
import { score } from '../../lib/format';
defineProps<{ value: number | null }>();
</script>
<template>
  <div
    class="library-score flex items-center gap-1 whitespace-nowrap text-accent tabular-nums"
    :aria-label="`Nota pessoal: ${score(value)} de 10`"
  >
    <Star class="size-[13px]" aria-hidden="true" /><strong class="text-sm font-semibold">{{
      score(value)
    }}</strong
    ><small class="text-[10px] text-muted">/ 10</small>
  </div>
</template>
