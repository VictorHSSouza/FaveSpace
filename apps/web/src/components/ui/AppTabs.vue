<script setup lang="ts" generic="T extends string">
defineProps<{ tabs: { value: T; label: string }[] }>();
const model = defineModel<T>({ required: true });
</script>

<!-- A linha de base é uma sombra interna: com borda + `-mb-px`, o overflow-x criava barra vertical. -->
<template>
  <div
    role="tablist"
    class="flex [scrollbar-width:none] gap-6 overflow-x-auto shadow-[inset_0_-1px_0_var(--color-line)]"
  >
    <button
      v-for="tab in tabs"
      :id="`tab-${tab.value}`"
      :key="tab.value"
      type="button"
      role="tab"
      :aria-selected="model === tab.value"
      :aria-controls="`panel-${tab.value}`"
      class="border-b-2 pb-4 text-sm font-medium whitespace-nowrap focus-ring transition-colors not-aria-selected:border-transparent not-aria-selected:text-muted not-aria-selected:hover:text-accent aria-selected:border-brand-strong aria-selected:text-accent"
      @click="model = tab.value"
    >
      {{ tab.label }}
    </button>
  </div>
</template>
