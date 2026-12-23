<script setup lang="ts">
import type { Visibility } from '@/api/types';
import { audiences } from '@/lib/format';
import AppDialog from './AppDialog.vue';
import AppIcon from './AppIcon.vue';

defineProps<{
  open: boolean;
  itemName: string;
  /** Audiências que o perfil permite (`allowed_visibilities`). */
  allowed: Visibility[];
  current?: Visibility;
  /** Uma linha de contexto acima das opções. */
  hint?: string;
}>();
const emit = defineEmits<{ close: []; pick: [value: Visibility] }>();

function pick(value: Visibility) {
  emit('pick', value);
  emit('close');
}
</script>

<!-- "Privacidade", aberto pelos três pontinhos: um clique escolhe e fecha. -->
<template>
  <AppDialog :open="open" title="Privacidade" :eyebrow="itemName" @close="emit('close')">
    <p v-if="hint" class="mb-3 text-sm text-muted">{{ hint }}</p>
    <ul class="-mx-3 flex flex-col">
      <li v-for="value in allowed" :key="value">
        <button
          type="button"
          class="flex w-full items-center gap-4 rounded-lg px-3 py-3 text-start focus-ring transition-colors hover:bg-hover"
          :aria-pressed="value === current"
          @click="pick(value)"
        >
          <span class="min-w-0 flex-1">
            <span class="block font-semibold">{{ audiences[value].label }}</span>
            <span class="block text-sm text-muted">{{ audiences[value].hint }}</span>
          </span>
          <AppIcon v-if="value === current" name="check" class="size-5 shrink-0 text-accent" />
        </button>
      </li>
    </ul>
  </AppDialog>
</template>
