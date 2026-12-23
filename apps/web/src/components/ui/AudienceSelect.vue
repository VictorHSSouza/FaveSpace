<script setup lang="ts">
import type { Visibility } from '@/api/types';
import { audiences } from '@/lib/format';

defineProps<{
  id: string;
  /** Audiências que o perfil permite (`allowed_visibilities`). */
  allowed: Visibility[];
  label?: string;
  hint?: string;
  error?: string;
}>();
const model = defineModel<Visibility>();
</script>

<!-- "Privacidade" nos formulários; fora deles, a escolha é pelo AudienceDialog. -->
<template>
  <div class="flex flex-col gap-2">
    <label :for="id" class="text-sm text-muted">{{ label ?? 'Privacidade' }}</label>
    <select
      :id="id"
      v-model="model"
      :aria-describedby="error || hint ? `${id}-hint` : undefined"
      class="field-quiet cursor-pointer dark:[&>option]:bg-canvas"
    >
      <option v-if="model && !allowed.includes(model)" :value="model">
        {{ audiences[model].label }}
      </option>
      <option v-for="value in allowed" :key="value" :value="value">
        {{ audiences[value].label }}
      </option>
    </select>
    <p v-if="error" :id="`${id}-hint`" class="text-xs text-red-600 dark:text-red-400">
      {{ error }}
    </p>
    <p v-else-if="hint" :id="`${id}-hint`" class="text-xs text-muted">{{ hint }}</p>
  </div>
</template>
