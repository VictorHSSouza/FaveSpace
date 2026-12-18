<script setup lang="ts">
import { ref, watch } from 'vue';
import { moderationApi } from '@/api';
import type { ProfileReportCategory } from '@/api/types';
import { useAction } from '@/composables/useAsync';
import { useToast } from '@/composables/useToast';
import AppDialog from '@/components/ui/AppDialog.vue';
import BaseButton from '@/components/ui/BaseButton.vue';
import FormAlert from '@/components/ui/FormAlert.vue';

const props = defineProps<{ open: boolean; userId: number; name: string }>();
const emit = defineEmits<{ close: [] }>();
const toast = useToast();

interface CategoryOption {
  value: ProfileReportCategory;
  label: string;
}
const categories: CategoryOption[] = [
  { value: 'photo', label: 'Foto de perfil' },
  { value: 'name', label: 'Nome ou nome de usuário' },
  { value: 'bio', label: 'Bio' },
  { value: 'spam', label: 'Spam ou conta falsa' },
  { value: 'other', label: 'Outro motivo' },
];
const category = ref<ProfileReportCategory | null>(null);
const reason = ref('');
watch(
  () => props.open,
  (open) => {
    if (!open) return;
    category.value = null;
    reason.value = '';
    send.error.value = '';
  },
);

const send = useAction(async () => {
  if (!category.value) return;
  await moderationApi.reportProfile(props.userId, category.value, reason.value.trim());
  toast.success('Denúncia enviada. A moderação vai analisar.');
  emit('close');
});
</script>

<!-- A pessoa não é avisada de quem denunciou. -->
<template>
  <AppDialog :open="open" :title="`Denunciar ${name}`" eyebrow="Denunciar" @close="emit('close')">
    <form class="flex flex-col gap-4" @submit.prevent="send.run()">
      <fieldset class="flex flex-col gap-2 text-sm">
        <legend class="mb-2 font-semibold">O que tem de errado no perfil?</legend>
        <label v-for="option in categories" :key="option.value" class="flex items-center gap-3">
          <input
            v-model="category"
            type="radio"
            name="category"
            :value="option.value"
            class="accent-brand-600"
          />
          {{ option.label }}
        </label>
      </fieldset>
      <label class="flex flex-col gap-2 text-sm">
        <span class="font-semibold"
          >Detalhes <span class="font-normal text-muted">(opcional)</span></span
        >
        <textarea
          v-model="reason"
          rows="3"
          maxlength="1000"
          class="rounded-lg border-2 border-line bg-canvas p-3 focus-ring"
          placeholder="Conte o que a moderação precisa saber."
        />
      </label>
      <FormAlert v-if="send.error.value">{{ send.error.value }}</FormAlert>
      <div class="flex justify-end gap-2">
        <BaseButton variant="ghost" @click="emit('close')">Cancelar</BaseButton>
        <BaseButton
          type="submit"
          variant="danger"
          :loading="send.pending.value"
          :disabled="!category"
        >
          Enviar denúncia
        </BaseButton>
      </div>
    </form>
  </AppDialog>
</template>
