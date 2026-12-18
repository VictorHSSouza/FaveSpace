<script setup lang="ts">
import type { PersonTaste } from '@/api/types';
import { plural } from '@/lib/format';

defineProps<{ compatibility: PersonTaste['compatibility'] }>();
</script>

<!-- "82% compatíveis · 14 animes em comum", numa linha de pessoa. Some sem animes em comum. -->
<template>
  <span
    v-if="compatibility.common_count"
    class="mt-1 w-fit rounded-full bg-brand/15 px-2.5 py-0.5 text-xs font-semibold text-ink-strong tabular-nums"
  >
    <template v-if="compatibility.percent !== null">
      {{ compatibility.percent }}% compatíveis ·
    </template>
    {{ plural(compatibility.common_count, 'anime', 'animes') }} em comum
  </span>
</template>
