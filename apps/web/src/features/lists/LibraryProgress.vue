<script setup lang="ts">
defineProps<{ title: string; progress: number | null; total?: number; percent?: number }>();
</script>
<template>
  <div
    class="flex flex-col gap-[5px] text-[11px] tabular-nums @[661px]/library:text-xs"
    :aria-label="`Progresso de ${title}`"
  >
    <span v-if="progress != null"
      >{{ progress }}<template v-if="total != null"> / {{ total }}</template
      ><small v-else class="text-[10px]"> episódios</small></span
    >
    <span v-else class="text-muted">—<span class="sr-only"> Não informado</span></span>
    <div
      v-if="percent != null"
      class="h-[3px] w-16 overflow-hidden rounded bg-line"
      aria-hidden="true"
    >
      <span class="block h-full bg-accent" :style="{ width: `${percent}%` }" />
    </div>
    <small v-else-if="total != null" class="text-[10px] text-muted"
      >{{ total }} {{ total === 1 ? 'episódio' : 'episódios' }}</small
    >
  </div>
</template>
