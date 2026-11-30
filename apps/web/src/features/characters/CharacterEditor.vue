<script setup lang="ts">
import type { CharacterEntry } from './types';
import { useCharacterEditor } from './useCharacterEditor';
import { canWrite } from '../auth/session';
import AppInput from '../../components/ui/AppInput.vue';
import AppTextarea from '../../components/ui/AppTextarea.vue';
import AppButton from '../../components/ui/AppButton.vue';
import FormField from '../../components/ui/FormField.vue';
import FieldErrors from '../../components/ui/FieldErrors.vue';
import StatusMessage from '../../components/ui/StatusMessage.vue';
import VisibilitySelect from '../profiles/VisibilitySelect.vue';
import TierSelect from '../tiers/TierSelect.vue';
const props = defineProps<{ characterId: number; name: string; entry?: CharacterEntry }>();
const emit = defineEmits<{ saved: []; cancel: [] }>();
const { form, busy, error, remaining, conflict, reloaded, save, reload } = useCharacterEditor(
  props,
  () => emit('saved'),
);
</script>
<template>
  <form class="flex flex-col gap-5" @submit.prevent="save">
    <FieldErrors :error="error" /><StatusMessage v-if="conflict"
      >Seu rascunho foi preservado.<AppButton type="button" @click="reload"
        >Recarregar dados para revisar</AppButton
      ></StatusMessage
    ><StatusMessage v-if="reloaded"
      >Dados atualizados. Revise os campos antes de salvar novamente.</StatusMessage
    ><FormField v-slot="{ control }" label="Nota pessoal" name="score" :error="error"
      ><AppInput
        v-bind="control"
        v-model.number="form.score"
        type="number"
        min="0"
        max="10"
        step="0.1" /></FormField
    ><TierSelect
      v-model:mode="form.tier_mode"
      v-model:tier="form.tier_id"
      category="character"
      :error="error"
    /><FormField v-slot="{ control }" label="Review" name="review" :error="error"
      ><AppTextarea v-bind="control" v-model="form.review" rows="5" maxlength="1000" /></FormField
    ><VisibilitySelect v-model="form.visibility" label="Audiência da lista" /><VisibilitySelect
      v-model="form.review_visibility"
      label="Audiência da review"
    /><VisibilitySelect v-model="form.history_visibility" label="Audiência do histórico" />
    <p v-if="remaining" class="text-sm text-muted">Aguarde {{ remaining }} segundos.</p>
    <div class="flex gap-3">
      <AppButton type="button" :disabled="busy" @click="emit('cancel')">Cancelar</AppButton
      ><AppButton type="submit" variant="primary" :disabled="busy || conflict || !canWrite()">{{
        busy ? 'Salvando…' : 'Salvar'
      }}</AppButton>
    </div>
  </form>
</template>
