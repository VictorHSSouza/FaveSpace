<script setup lang="ts">
import { ref } from 'vue';
import type { PersonalTier, TierSetting, TierCategory } from './types';
import { useTierActions } from './useTierActions';
import { statusOf } from '../../lib/http';
import FormField from '../../components/ui/FormField.vue';
import AppInput from '../../components/ui/AppInput.vue';
import AppButton from '../../components/ui/AppButton.vue';
import FieldErrors from '../../components/ui/FieldErrors.vue';
import StatusMessage from '../../components/ui/StatusMessage.vue';
const props = defineProps<{ category: TierCategory; scale: TierSetting }>();
const emit = defineEmits<{ saved: [] }>();
const draft = ref<Partial<PersonalTier>[]>(props.scale.tiers.map((t) => ({ ...t }))),
  revision = ref(props.scale.revision),
  conflict = ref(false);
const latestScale = ref<TierSetting>();
const { busy, error, save, reload, run } = useTierActions();
async function submit() {
  if (conflict.value) return;
  if (await save(props.category, revision.value, draft.value)) emit('saved');
  else if (statusOf(error.value) === 409) conflict.value = true;
}
async function refresh() {
  await run(async () => {
    const latest = await reload(props.category);
    latestScale.value = latest;
    revision.value = latest.revision;
    conflict.value = false;
  });
}
</script>
<template>
  <form class="flex flex-col gap-5" @submit.prevent="submit">
    <p class="text-sm text-muted">
      Faixas da maior para a menor. Use limites distintos e inclua zero. Tiers escolhidos
      manualmente são preservados.
    </p>
    <FieldErrors :error="error" /><StatusMessage v-if="conflict"
      >A escala mudou. Seu rascunho foi preservado.<AppButton
        type="button"
        :disabled="busy"
        @click="refresh"
        >Recarregar revisão para conferir</AppButton
      ></StatusMessage
    >
    <StatusMessage v-if="latestScale"
      >Escala atual no servidor:
      {{ latestScale.tiers.map((tier) => `${tier.name} ≥ ${tier.minimum_score}`).join('; ') }}.
      Revise seu rascunho antes de salvar.</StatusMessage
    >
    <ol class="flex flex-col gap-4">
      <li
        v-for="(tier, index) in draft"
        :key="index"
        class="grid grid-cols-[minmax(0,1fr)_minmax(0,1fr)_auto] items-end gap-2"
      >
        <FormField
          v-slot="{ control }"
          :label="`Nome da faixa ${index + 1}`"
          :name="`tiers.${index}.name`"
          :error="error"
          ><AppInput v-bind="control" v-model="tier.name" required maxlength="50" /></FormField
        ><FormField
          v-slot="{ control }"
          :label="`Nota mínima ${index + 1}`"
          :name="`tiers.${index}.minimum_score`"
          :error="error"
          ><AppInput
            v-bind="control"
            v-model.number="tier.minimum_score"
            type="number"
            min="0"
            max="10"
            step="0.1"
            required /></FormField
        ><AppButton
          type="button"
          size="sm"
          :disabled="draft.length <= 1"
          :aria-label="`Remover faixa ${index + 1}`"
          @click="draft.splice(index, 1)"
          >×</AppButton
        >
      </li>
    </ol>
    <AppButton
      type="button"
      :disabled="draft.length >= 30"
      @click="draft.push({ name: '', minimum_score: 0 })"
      >Adicionar faixa</AppButton
    ><AppButton type="submit" variant="primary" :disabled="busy || conflict"
      >Salvar escala</AppButton
    >
  </form>
</template>
