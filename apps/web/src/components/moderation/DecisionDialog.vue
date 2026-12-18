<script setup lang="ts">
import { ref, watch } from 'vue';
import { useAction } from '@/composables/useAsync';
import type { Decision } from '@/lib/moderation';
import AppDialog from '@/components/ui/AppDialog.vue';
import BaseButton from '@/components/ui/BaseButton.vue';
import FormAlert from '@/components/ui/FormAlert.vue';

/** Toda decisão da moderação leva um motivo, que fica no histórico. */
const props = defineProps<{ decision: Decision | null }>();
const emit = defineEmits<{ close: []; done: [] }>();

const reason = ref('');
watch(
  () => props.decision,
  () => {
    reason.value = '';
    send.error.value = '';
  },
);
const send = useAction(async () => {
  if (!props.decision) return;
  await props.decision.run(reason.value.trim());
  emit('done');
});
</script>

<template>
  <AppDialog
    :open="!!decision"
    :title="decision?.title ?? ''"
    eyebrow="Moderação"
    class="max-w-md"
    @close="emit('close')"
  >
    <form v-if="decision" class="flex flex-col gap-4" @submit.prevent="send.run()">
      <p class="text-sm text-muted">{{ decision.message }}</p>
      <label class="flex flex-col gap-2 text-sm">
        <span class="font-semibold">Motivo</span>
        <textarea
          v-model="reason"
          rows="3"
          maxlength="1000"
          required
          class="rounded-lg border-2 border-line bg-canvas p-3 focus-ring"
          placeholder="Fica no histórico da moderação."
        />
      </label>
      <FormAlert v-if="send.error.value">{{ send.error.value }}</FormAlert>
      <div class="flex justify-end gap-2">
        <BaseButton variant="ghost" @click="emit('close')">Cancelar</BaseButton>
        <BaseButton
          type="submit"
          :variant="decision.danger ? 'danger' : 'primary'"
          :loading="send.pending.value"
          :disabled="!reason.trim()"
        >
          {{ decision.action }}
        </BaseButton>
      </div>
    </form>
  </AppDialog>
</template>
