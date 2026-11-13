<script setup lang="ts">
import type { Visibility } from '../../types/api';
import { visibilityLabels } from '../../lib/format';
defineProps<{ label?: string; disabled?: boolean }>();
const model = defineModel<Visibility>({ required: true });
</script>
<template>
  <label
    >{{ label || 'Audiência'
    }}<select v-model="model" :disabled="disabled" :aria-label="label || 'Audiência'">
      <option v-for="(text, value) in visibilityLabels" :key="value" :value="value">
        {{ text }}
      </option>
    </select></label
  >
</template>
