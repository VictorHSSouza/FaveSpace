<script setup lang="ts">
defineProps<{ label: string; hint?: string; checked: boolean; disabled?: boolean }>();
/** Quem usa salva na hora e, se falhar, devolve o `checked` do campo ao valor anterior. */
defineEmits<{ change: [event: Event] }>();
</script>

<!-- Liga e desliga: a linha inteira é clicável. -->
<template>
  <label
    class="flex cursor-pointer items-center justify-between gap-5 border-b border-line py-4 last:border-b-0 has-disabled:cursor-default"
  >
    <span class="min-w-0">
      <span class="font-semibold">{{ label }}</span>
      <span v-if="hint" class="block text-sm text-muted">{{ hint }}</span>
    </span>
    <input
      type="checkbox"
      role="switch"
      class="relative h-6.5 w-11 shrink-0 cursor-[inherit] appearance-none rounded-full bg-gray-500 focus-ring transition-colors after:absolute after:start-0.75 after:top-0.75 after:size-5 after:rounded-full after:bg-white after:transition-transform checked:bg-brand-700 checked:after:translate-x-4.5 disabled:opacity-60 motion-reduce:after:transition-none"
      :checked="checked"
      :disabled="disabled"
      @change="$emit('change', $event)"
    />
  </label>
</template>
