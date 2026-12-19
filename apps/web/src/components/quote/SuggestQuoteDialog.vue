<script setup lang="ts">
import { computed, reactive, ref, watch } from 'vue';
import { characterApi } from '@/api';
import type { Character } from '@/api/types';
import { useAction } from '@/composables/useAsync';
import { useToast } from '@/composables/useToast';
import AppDialog from '@/components/ui/AppDialog.vue';
import BaseButton from '@/components/ui/BaseButton.vue';
import FormAlert from '@/components/ui/FormAlert.vue';
import CharacterPicker from '@/components/character/CharacterPicker.vue';

type Chosen = Pick<Character, 'id' | 'name' | 'name_kanji' | 'image'>;
/** `character`: quem já vem escolhido (dá para trocar); sem ele, a janela começa pela busca. */
const props = defineProps<{ open: boolean; character?: Chosen | null }>();
const emit = defineEmits<{ close: [] }>();
const toast = useToast();

const languages = [
  { value: 'pt-BR', label: 'Português' },
  { value: 'en', label: 'Inglês' },
  { value: 'ja', label: 'Japonês' },
  { value: 'es', label: 'Espanhol' },
];
const form = reactive({ text: '', language: 'pt-BR', is_spoiler: false });
const chosen = ref<Chosen | null>(null);
const title = computed(() =>
  chosen.value ? `Uma frase de ${chosen.value.name}` : 'Qual personagem disse?',
);

const send = useAction(() =>
  characterApi.suggestQuote({
    character_id: chosen.value?.id ?? 0,
    ...form,
    text: form.text.trim(),
  }),
);
// Ao abrir, começa do zero, com o personagem que veio escolhido (se veio).
watch(
  () => props.open,
  (open) => {
    if (!open) return;
    Object.assign(form, { text: '', language: 'pt-BR', is_spoiler: false });
    chosen.value = props.character ?? null;
    send.error.value = '';
    send.fields.value = {};
  },
  { immediate: true },
);
async function submit() {
  if (!chosen.value) {
    send.fields.value = { character_id: ['Escolha o personagem.'] };
    return;
  }
  const name = chosen.value.name;
  if (!(await send.run())) return;
  toast.success(`Citação enviada! Ela aparece na página de ${name} quando a moderação aprovar.`);
  emit('close');
}
</script>

<!-- Sugerir uma frase marcante do personagem; entra na fila da moderação. -->
<template>
  <AppDialog :open="open" :title="title" eyebrow="Sugerir citação" @close="emit('close')">
    <form class="flex flex-col gap-4" @submit.prevent="submit">
      <FormAlert v-if="send.error.value && !Object.keys(send.fields.value).length">
        {{ send.error.value }}
      </FormAlert>
      <CharacterPicker
        id="suggest-quote-character"
        v-model="chosen"
        :error="send.fields.value.character_id?.[0]"
      />
      <label class="flex flex-col gap-2 text-sm">
        <span class="font-semibold">Citação</span>
        <textarea
          v-model="form.text"
          rows="4"
          required
          minlength="3"
          maxlength="500"
          class="rounded-lg border-2 border-line bg-canvas p-3 font-serif text-lg focus-ring"
          placeholder="A frase como aparece no anime…"
        />
        <span class="text-xs text-muted">{{ form.text.length }}/500</span>
        <span v-if="send.fields.value.text" class="text-xs text-red-600 dark:text-red-400">
          {{ send.fields.value.text[0] }}
        </span>
      </label>
      <div class="flex flex-wrap items-center justify-between gap-4 text-sm">
        <label class="flex items-center gap-2">
          Idioma
          <select
            v-model="form.language"
            class="rounded-lg border-2 border-line bg-canvas px-2 py-1 focus-ring"
          >
            <option v-for="language in languages" :key="language.value" :value="language.value">
              {{ language.label }}
            </option>
          </select>
        </label>
        <label class="flex items-center gap-2">
          <input v-model="form.is_spoiler" type="checkbox" class="accent-brand-600" />
          Contém spoiler
        </label>
      </div>
      <p class="text-xs text-muted">
        A moderação confere antes de publicar. Você pode sugerir até 5 citações por dia.
      </p>
      <div class="flex justify-end gap-2">
        <BaseButton variant="ghost" @click="emit('close')">Cancelar</BaseButton>
        <BaseButton
          type="submit"
          :loading="send.pending.value"
          :disabled="!chosen || form.text.trim().length < 3"
        >
          Enviar
        </BaseButton>
      </div>
    </form>
  </AppDialog>
</template>
