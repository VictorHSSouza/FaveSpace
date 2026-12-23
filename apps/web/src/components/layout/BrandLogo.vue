<script setup lang="ts">
import {
  BAR_RADIUS,
  BRAND_WIDTH,
  LETTER_STROKE,
  SYMBOL_WIDTH,
  WORD_X,
  brandBars,
  letterFill,
  letterStrokes,
  slant,
} from '@/lib/brand';

/** Acompanha o tamanho do texto (`text-2xl`…). `compact` mostra só o símbolo. */
withDefaults(defineProps<{ compact?: boolean; to?: string }>(), { to: '/' });
</script>

<template>
  <RouterLink
    :to="to"
    class="inline-flex rounded-md text-ink-strong focus-ring"
    :class="{ '-m-2 p-2': compact }"
    aria-label="FaveSpace — início"
  >
    <svg
      :viewBox="compact ? `0 -137 ${SYMBOL_WIDTH} 150` : `0 -164 ${BRAND_WIDTH} 230`"
      class="w-auto"
      :class="compact ? 'h-[1em]' : 'h-[1.25em]'"
      fill="currentColor"
      aria-hidden="true"
    >
      <g :transform="`translate(${slant.shift} 0) skewX(${slant.angle})`">
        <rect
          v-for="(bar, index) in brandBars"
          :key="index"
          v-bind="bar"
          :rx="BAR_RADIUS"
          :class="{
            'text-social': index === 1,
            'text-brand-600 dark:text-brand': index === 2,
          }"
        />
      </g>
      <g v-if="!compact" :transform="`translate(${WORD_X} 0)`">
        <path :d="letterStrokes" fill="none" stroke="currentColor" :stroke-width="LETTER_STROKE" />
        <path :d="letterFill" />
      </g>
    </svg>
  </RouterLink>
</template>
