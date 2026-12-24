<script setup lang="ts">
import type { Visibility } from '@/api/types';
import { audiences } from '@/lib/format';

defineProps<{ allowed: Visibility[]; name: string }>();
const model = defineModel<Visibility>();
</script>

<!-- Quem vê, uma opção por cartão. Sem valor, nenhuma vem marcada. -->
<template>
  <label
    v-for="value in allowed"
    :key="value"
    class="flex cursor-pointer items-start gap-3 rounded-xl border-2 border-line p-4 transition-colors hover:bg-hover has-checked:border-brand-strong has-checked:bg-brand/10 has-focus-visible:ring-2 has-focus-visible:ring-brand-strong"
  >
    <input v-model="model" type="radio" :value="value" :name="name" class="mt-1 accent-brand-600" />
    <span>
      <span class="block font-semibold">{{ audiences[value].label }}</span>
      <span class="text-sm text-muted">{{ audiences[value].hint }}</span>
    </span>
  </label>
</template>
