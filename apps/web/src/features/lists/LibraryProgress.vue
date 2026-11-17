<script setup lang="ts">
defineProps<{ title: string; progress: number | null; total?: number }>();
</script>
<template>
  <span
    v-if="progress != null || total != null"
    class="library-progress tabular-nums"
    :aria-label="`Progresso de ${title}`"
  >
    <template v-if="progress != null">
      {{ progress }}<template v-if="total != null"> / {{ total }}</template>
      {{ (total ?? progress) === 1 ? 'episódio' : 'episódios'
      }}<template v-if="total == null"> {{ progress === 1 ? 'assistido' : 'assistidos' }}</template>
    </template>
    <template v-else>{{ total }} {{ total === 1 ? 'episódio' : 'episódios' }}</template>
  </span>
</template>
