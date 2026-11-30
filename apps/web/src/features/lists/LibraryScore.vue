<script setup lang="ts">
import { Star } from 'lucide-vue-next';
import { score } from '../../lib/format';
defineProps<{ value: number | null; prominent?: boolean }>();
</script>
<template>
  <div
    class="library-score flex items-center gap-1 whitespace-nowrap text-accent tabular-nums"
    :aria-label="value == null ? 'Sem nota pessoal' : `Nota pessoal: ${score(value)} de 10`"
  >
    <span v-if="value == null" class="text-sm text-muted">Sem nota</span>
    <template v-else
      ><Star class="size-4" aria-hidden="true" /><strong
        :class="prominent ? 'text-3xl font-bold' : 'text-sm font-semibold'"
        >{{ score(value) }}</strong
      ><small class="text-xs text-muted">/ 10</small></template
    >
  </div>
</template>
