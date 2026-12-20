<script setup lang="ts" generic="T extends string">
/** Abas em pílula com a contagem ao lado (a contagem some enquanto não chega). */
defineProps<{ tabs: { value: T; label: string; count?: number | null }[]; label: string }>();
const model = defineModel<T>({ required: true });
</script>

<template>
  <div role="tablist" :aria-label="label" class="flex flex-wrap gap-1">
    <button
      v-for="tab in tabs"
      :id="`tab-${tab.value}`"
      :key="tab.value"
      type="button"
      role="tab"
      :aria-selected="model === tab.value"
      :aria-controls="`panel-${tab.value}`"
      class="inline-flex items-center gap-2 rounded-full px-3.5 py-1.5 text-sm focus-ring transition-colors not-aria-selected:text-muted not-aria-selected:hover:bg-hover not-aria-selected:hover:text-ink aria-selected:bg-ink-strong aria-selected:font-medium aria-selected:text-canvas"
      @click="model = tab.value"
    >
      {{ tab.label }}
      <span
        v-if="tab.count"
        class="rounded-full bg-current/15 px-1.5 text-xs tabular-nums"
        aria-hidden="true"
      >
        {{ tab.count }}
      </span>
      <span v-if="tab.count" class="sr-only">({{ tab.count }})</span>
    </button>
  </div>
</template>
