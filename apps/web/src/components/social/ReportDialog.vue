<script setup lang="ts">
import { ref, watch } from 'vue';
import AppDialog from '@/components/ui/AppDialog.vue';
import BaseButton from '@/components/ui/BaseButton.vue';

const props = defineProps<{ open: boolean; title: string; pending?: boolean }>();
const emit = defineEmits<{ close: []; submit: [reason: string] }>();

const reason = ref('');
watch(
  () => props.open,
  (open) => {
    if (open) reason.value = '';
  },
);
</script>

<!-- Denúncia de resenha ou comentário: só o motivo, a moderação decide. -->
<template>
  <AppDialog :open="open" :title="title" eyebrow="Denunciar" @close="emit('close')">
    <form class="flex flex-col gap-4" @submit.prevent="emit('submit', reason.trim())">
      <label class="flex flex-col gap-2 text-sm">
        <span class="font-semibold">O que tem de errado?</span>
        <textarea
          v-model="reason"
          rows="4"
          maxlength="1000"
          required
          class="rounded-lg border-2 border-line bg-canvas p-3 focus-ring"
          placeholder="Spoiler sem aviso, ofensa, spam…"
        />
      </label>
      <div class="flex justify-end gap-2">
        <BaseButton variant="ghost" @click="emit('close')">Cancelar</BaseButton>
        <BaseButton type="submit" variant="danger" :loading="pending" :disabled="!reason.trim()">
          Enviar denúncia
        </BaseButton>
      </div>
    </form>
  </AppDialog>
</template>
