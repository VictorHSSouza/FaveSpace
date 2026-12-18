<script setup lang="ts">
import { formatScore } from '@/lib/format';

defineProps<{ id: string; label?: string; error?: string }>();
/** Nota como texto ('' = sem nota), igual ao que a API recebe depois de convertido. */
const model = defineModel<string>({ required: true });
</script>

<!-- Nota de 0 a 10 com um controle deslizante e o número em destaque. -->
<template>
  <div class="flex flex-col gap-2">
    <div class="flex items-baseline justify-between gap-4">
      <label :for="id" class="text-sm text-muted">{{ label ?? 'Sua nota' }}</label>
      <p class="tabular-nums">
        <span class="text-3xl font-bold text-ink-strong">{{
          model === '' ? '–' : formatScore(Number(model))
        }}</span>
        <span class="text-sm text-muted"> / 10</span>
      </p>
    </div>
    <input
      :id="id"
      v-model="model"
      type="range"
      min="0"
      max="10"
      step="0.1"
      class="w-full accent-brand-500"
      :class="model === '' && 'opacity-40'"
      :aria-valuetext="model === '' ? 'Sem nota' : `${formatScore(model)} de 10`"
    />
    <div class="flex justify-between text-xs text-muted">
      <span>0</span>
      <button
        v-if="model !== ''"
        type="button"
        class="tap underline-offset-4 hover:text-ink hover:underline"
        @click="model = ''"
      >
        tirar a nota
      </button>
      <span>10</span>
    </div>
    <p v-if="error" class="text-xs text-red-600 dark:text-red-400">{{ error }}</p>
  </div>
</template>
