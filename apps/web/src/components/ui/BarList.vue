<script setup lang="ts">
import type { Bar } from '@/lib/stats';

/**
 * Barras horizontais com o valor escrito ao lado: legíveis sem legenda nem eixo.
 * `format` transforma o valor exibido (por exemplo, nota com uma casa).
 */
withDefaults(defineProps<{ bars: Bar[]; label: string; format?: (value: number) => string }>(), {
  format: (value: number) => String(value),
});
</script>

<template>
  <ul class="flex flex-col gap-4" :aria-label="label">
    <li v-for="bar in bars" :key="bar.key" class="flex flex-col gap-1.5 text-sm">
      <span class="flex items-baseline gap-3">
        <span class="min-w-0 flex-1 truncate text-ink" :title="bar.label">{{ bar.label }}</span>
        <span class="whitespace-nowrap">
          <strong class="font-semibold text-ink-strong tabular-nums">{{
            format(bar.value)
          }}</strong>
          <span v-if="bar.hint" class="ms-2 text-muted">{{ bar.hint }}</span>
        </span>
      </span>
      <span class="h-2 overflow-hidden rounded-full bg-hover" aria-hidden="true">
        <span
          class="block h-full rounded-full bg-accent transition-[width] duration-500"
          :style="{ width: `${bar.percent}%` }"
        />
      </span>
    </li>
  </ul>
</template>
