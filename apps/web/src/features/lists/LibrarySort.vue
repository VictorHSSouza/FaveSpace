<script setup lang="ts">
import { ArrowDownWideNarrow } from 'lucide-vue-next';
import AppSelect from '../../components/ui/AppSelect.vue';
import type { LibraryChoice } from './types';

defineProps<{ options: LibraryChoice[]; label: string }>();
const model = defineModel<string>({ required: true });
</script>

<template>
  <label class="inline-flex max-w-full min-w-0 items-center gap-1.5 text-muted">
    <ArrowDownWideNarrow class="size-3.5 shrink-0" aria-hidden="true" />
    <span class="sr-only">Ordenar por</span>
    <AppSelect
      v-model="model"
      :disabled="!options.length"
      class="h-8 w-auto max-w-full border-0 bg-transparent py-1 pr-1 pl-1 text-xs pointer-coarse:min-h-touch pointer-coarse:text-touch"
    >
      <option v-if="!options.some((option) => option.value === model)" :value="model">
        {{ label }}
      </option>
      <option v-for="option in options" :key="option.value" :value="option.value">
        {{ option.label }}
      </option>
    </AppSelect>
  </label>
</template>
