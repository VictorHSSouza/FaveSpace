<script setup lang="ts" generic="T extends string">
import { computed } from 'vue';
import AppIcon from './AppIcon.vue';

const props = defineProps<{ options: { value: T; label: string }[]; label: string }>();
const model = defineModel<T>({ required: true });
const current = computed(() => props.options.find((option) => option.value === model.value));
</script>

<!-- Select nativo invisível sobre um texto: mantém teclado e leitor de tela, sem cara de formulário. -->
<template>
  <label
    class="relative inline-flex shrink-0 items-center gap-1 rounded-md px-3 py-1 text-sm whitespace-nowrap text-muted transition-colors hover:text-ink has-focus-visible:ring-2 has-focus-visible:ring-brand-strong"
  >
    <span>{{ label }}</span>
    <span class="font-medium text-ink-strong">{{ current?.label }}</span>
    <AppIcon name="chevronDown" class="size-3.5" />
    <select
      v-model="model"
      class="absolute inset-0 cursor-pointer appearance-none ps-3 capitalize opacity-0 outline-none"
    >
      <option v-for="option in options" :key="option.value" :value="option.value">
        {{ option.label }}
      </option>
    </select>
  </label>
</template>
