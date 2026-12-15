<script setup lang="ts">
import { formatScore } from '@/lib/format';

defineProps<{ score?: number | null }>();
</script>

<!-- Sem nota, diz isso por extenso em vez de uma estrela com traço. -->
<template>
  <span v-if="score == null" class="text-sm whitespace-nowrap text-muted">Sem nota</span>
  <span v-else class="font-semibold whitespace-nowrap text-accent">★ {{ formatScore(score) }}</span>
</template>
