<script setup lang="ts" generic="T extends string">
import AppIcon from './AppIcon.vue';
import type { IconName } from './icons';

defineProps<{ options: { value: T; label: string; icon: IconName }[]; label: string }>();
const model = defineModel<T>({ required: true });
</script>

<template>
  <div
    role="group"
    :aria-label="label"
    class="flex items-center gap-1 rounded-lg border border-line bg-hover p-1"
  >
    <button
      v-for="option in options"
      :key="option.value"
      type="button"
      :title="option.label"
      :aria-label="option.label"
      :aria-pressed="model === option.value"
      class="rounded-md p-2.5 focus-ring transition-colors not-aria-pressed:text-muted not-aria-pressed:hover:bg-gray-200 aria-pressed:bg-brand aria-pressed:text-on-brand dark:not-aria-pressed:hover:bg-slate-800"
      @click="model = option.value"
    >
      <AppIcon :name="option.icon" class="size-5" />
    </button>
  </div>
</template>
