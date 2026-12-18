<script setup lang="ts">
import { reactive, watch } from 'vue';
import { challengeApi } from '@/api';
import { useAction } from '@/composables/useAsync';
import { useToast } from '@/composables/useToast';
import AppDialog from '@/components/ui/AppDialog.vue';
import BaseButton from '@/components/ui/BaseButton.vue';
import FormAlert from '@/components/ui/FormAlert.vue';

const props = defineProps<{ open: boolean }>();
const emit = defineEmits<{ close: [] }>();
const toast = useToast();

const sizes = [
  { value: 1, label: 'Um personagem', hint: 'Melhor vilão, mais forte…' },
  { value: 2, label: 'Dupla ou casal', hint: 'Melhor casal, rivalidade…' },
  { value: 3, label: 'Trio', hint: 'Melhor trio de amigos…' },
];
const form = reactive({ title: '', description: '', group_size: 1 });
watch(
  () => props.open,
  (open) => {
    if (open) Object.assign(form, { title: '', description: '', group_size: 1 });
  },
);

const send = useAction(() =>
  challengeApi.suggest({
    title: form.title.trim(),
    description: form.description.trim() || null,
    group_size: form.group_size,
  }),
);
async function submit() {
  if (!(await send.run())) return;
  toast.success('Sugestão enviada! Ela aparece para todo mundo quando a moderação aprovar.');
  emit('close');
}
</script>

<!-- Sugerir um desafio: título, descrição e quantos personagens formam cada escolha. -->
<template>
  <AppDialog :open="open" title="Sugerir um desafio" eyebrow="Desafios" @close="emit('close')">
    <form class="flex flex-col gap-5" @submit.prevent="submit">
      <FormAlert v-if="send.error.value && !Object.keys(send.fields.value).length">
        {{ send.error.value }}
      </FormAlert>
      <label class="flex flex-col gap-2 text-sm">
        <span class="font-semibold">Título</span>
        <input
          v-model="form.title"
          required
          minlength="3"
          maxlength="120"
          class="rounded-lg border-2 border-line bg-canvas p-3 focus-ring"
          placeholder="Ex.: Melhor mentor"
        />
        <span v-if="send.fields.value.title" class="text-xs text-red-600 dark:text-red-400">
          {{ send.fields.value.title[0] }}
        </span>
      </label>
      <label class="flex flex-col gap-2 text-sm">
        <span class="font-semibold">Descrição <span class="text-muted">(opcional)</span></span>
        <textarea
          v-model="form.description"
          rows="2"
          maxlength="500"
          class="rounded-lg border-2 border-line bg-canvas p-3 focus-ring"
          placeholder="O que conta para escolher?"
        />
      </label>
      <fieldset class="flex flex-col gap-2 text-sm">
        <legend class="mb-2 font-semibold">Cada escolha tem</legend>
        <div class="grid gap-2 sm:grid-cols-3">
          <label
            v-for="size in sizes"
            :key="size.value"
            class="flex cursor-pointer flex-col gap-1 rounded-xl border-2 border-line p-3 hover:bg-hover has-checked:border-brand-strong has-checked:bg-brand/10"
          >
            <span class="flex items-center gap-2 font-semibold">
              <input
                v-model="form.group_size"
                type="radio"
                :value="size.value"
                class="accent-brand-600"
              />
              {{ size.label }}
            </span>
            <span class="text-xs text-muted">{{ size.hint }}</span>
          </label>
        </div>
      </fieldset>
      <div class="flex justify-end gap-2">
        <BaseButton variant="ghost" @click="emit('close')">Cancelar</BaseButton>
        <BaseButton
          type="submit"
          :loading="send.pending.value"
          :disabled="form.title.trim().length < 3"
        >
          Enviar sugestão
        </BaseButton>
      </div>
    </form>
  </AppDialog>
</template>
