<script setup lang="ts">
import type { Bar } from '@/lib/stats';

/**
 * Colunas verticais com o rótulo embaixo e o valor em cima (oculto quando zero).
 * O texto alternativo resume os valores para leitores de tela.
 */
const props = defineProps<{ bars: Bar[]; label: string; highlight?: string | null }>();

const summary = () =>
  `${props.label}: ${props.bars.map((bar) => `${bar.label}: ${bar.value}`).join(', ')}`;
</script>

<template>
  <figure class="flex flex-col gap-2" role="img" :aria-label="summary()">
    <div class="flex h-40 items-end gap-1.5 sm:gap-2" aria-hidden="true">
      <div
        v-for="bar in bars"
        :key="bar.key"
        class="flex h-full flex-1 flex-col items-center justify-end gap-1"
      >
        <span v-if="bar.value" class="text-xs font-semibold text-ink-strong tabular-nums">
          {{ bar.value }}
        </span>
        <span
          class="w-full rounded-t transition-[height] duration-500"
          :class="bar.key === highlight ? 'bg-accent' : 'bg-accent/40'"
          :style="{ height: `${bar.percent * 0.85}%` }"
        />
      </div>
    </div>
    <div class="flex gap-1.5 border-t border-line pt-1 sm:gap-2" aria-hidden="true">
      <span
        v-for="bar in bars"
        :key="bar.key"
        class="flex-1 text-center text-xs text-muted tabular-nums"
      >
        {{ bar.label }}
      </span>
    </div>
  </figure>
</template>
