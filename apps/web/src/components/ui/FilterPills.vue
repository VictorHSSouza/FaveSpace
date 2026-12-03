<script setup lang="ts" generic="T extends string">
defineProps<{ options: { value: T; label: string }[]; label: string }>();
const model = defineModel<T>({ required: true });
</script>

<!-- Filtro de opção única em forma de texto: discreto, só a opção ativa ganha fundo. -->
<template>
  <div role="group" :aria-label="label" class="flex flex-wrap gap-1">
    <button
      v-for="option in options"
      :key="option.value"
      type="button"
      :aria-pressed="model === option.value"
      class="rounded-full px-3 py-1 text-sm focus-ring transition-colors not-aria-pressed:text-muted not-aria-pressed:hover:text-ink aria-pressed:bg-ink-strong aria-pressed:font-medium aria-pressed:text-canvas"
      @click="model = option.value"
    >
      {{ option.label }}
    </button>
  </div>
</template>
