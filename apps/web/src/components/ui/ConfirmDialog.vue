<script setup lang="ts">
import { ref, watch } from 'vue';
import { useRoute } from 'vue-router';
import { useConfirm, type ConfirmOptions } from '@/composables/useConfirm';
import AppDialog from './AppDialog.vue';
import BaseButton from './BaseButton.vue';

/** Confirmação com a cara do site. Fica uma só, no App; as telas usam `useConfirm`. */
const { request, answer } = useConfirm();
const options = ref<ConfirmOptions>({ title: '', action: '' });
watch(request, (current) => current && (options.value = current.options));

// Sair da página (voltar do navegador, por exemplo) cancela.
const route = useRoute();
watch(
  () => route.path,
  () => answer(false),
);
</script>

<template>
  <AppDialog :open="!!request" :title="options.title" class="max-w-md" @close="answer(false)">
    <div v-if="request" class="flex flex-col gap-6">
      <p v-if="options.message" class="break-words text-muted">{{ options.message }}</p>
      <div class="flex justify-end gap-2">
        <BaseButton variant="ghost" :autofocus="options.danger" @click="answer(false)">
          Cancelar
        </BaseButton>
        <BaseButton
          :variant="options.danger ? 'danger' : 'primary'"
          :autofocus="!options.danger"
          @click="answer(true)"
        >
          {{ options.action }}
        </BaseButton>
      </div>
    </div>
  </AppDialog>
</template>
