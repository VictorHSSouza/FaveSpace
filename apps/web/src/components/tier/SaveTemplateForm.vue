<script setup lang="ts">
import { computed, ref } from 'vue';
import { tierApi } from '@/api';
import type { SavedTierTemplate } from '@/api/types';
import { useAction } from '@/composables/useAsync';
import { MAX_TIER_NAME, sameName, scalePayload, type TierDraft } from '@/lib/tiers';
import BaseButton from '@/components/ui/BaseButton.vue';
import FormField from '@/components/ui/FormField.vue';

/** Dá um nome aos tiers e salva nos meus modelos. Um nome que já existe substitui o modelo. */
const props = defineProps<{
  draft: TierDraft[];
  saved: SavedTierTemplate[];
  label: string;
  suggestion?: string;
  disabled?: boolean;
}>();
const emit = defineEmits<{ saved: [template: SavedTierTemplate] }>();

const name = ref((props.suggestion ?? '').slice(0, MAX_TIER_NAME));
const replaced = computed(() => props.saved.find((other) => sameName(other.name, name.value)));
const { run, pending, error, fields } = useAction(() =>
  tierApi.saveTemplate({
    name: name.value.trim(),
    tiers: scalePayload(props.draft).map(({ name, minimum_score, color }) => ({
      name,
      minimum_score,
      color,
    })),
  }),
);
const canSave = computed(() => !!name.value.trim() && !props.disabled && !pending.value);
async function save() {
  if (!canSave.value) return;
  const template = await run();
  if (!template) return;
  name.value = '';
  emit('saved', template);
}
</script>

<template>
  <form class="border-t border-line pt-4" @submit.prevent="save">
    <FormField
      for="template-name"
      :label="label"
      :hint="
        replaced
          ? `O modelo “${replaced.name}” será substituído.`
          : 'Guarda nomes, notas e cores, sem os itens.'
      "
      :errors="fields.name ?? (error ? [error] : undefined)"
    >
      <div class="flex gap-2">
        <input
          id="template-name"
          v-model="name"
          type="text"
          class="field min-w-0 grow"
          placeholder="Nome do modelo"
          :maxlength="MAX_TIER_NAME"
        />
        <BaseButton type="submit" :disabled="!canSave" :loading="pending">
          {{ replaced ? 'Substituir' : 'Salvar' }}
        </BaseButton>
      </div>
    </FormField>
  </form>
</template>
