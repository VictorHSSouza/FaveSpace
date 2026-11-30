<script setup lang="ts">
import TierSelect from '../tiers/TierSelect.vue';
import FormField from '../../components/ui/FormField.vue';
import StatusMessage from '../../components/ui/StatusMessage.vue';
import AppButton from '../../components/ui/AppButton.vue';
import AppInput from '../../components/ui/AppInput.vue';
import AppSelect from '../../components/ui/AppSelect.vue';
import AppTextarea from '../../components/ui/AppTextarea.vue';
import FieldErrors from '../../components/ui/FieldErrors.vue';
import VisibilitySelect from '../profiles/VisibilitySelect.vue';
import { useListEditor, type ListEditorProps } from './useListEditor';
import type { ListEntry, SeasonEntry } from './types';
import { canWrite } from '../auth/session';
import { numberOrNull } from './form';
import { statusLabel } from '../../lib/format';
const props = defineProps<ListEditorProps>();
const emit = defineEmits<{ saved: [entry: ListEntry | SeasonEntry]; cancel: [] }>();
const {
  target,
  initial,
  form,
  reviewAudienceChosen,
  historyAudienceChosen,
  busy,
  error,
  remaining,
  conflict,
  reloaded,
  statuses,
  completed,
  save,
  reload,
} = useListEditor(props, emit);
</script>
<template>
  <form class="flex flex-col gap-5" @submit.prevent="save">
    <FieldErrors :error="error" />
    <StatusMessage v-if="conflict">
      Seu rascunho foi preservado.
      <AppButton type="button" :disabled="busy" @click="reload" variant="ghost">
        Recarregar dados para revisar
      </AppButton>
    </StatusMessage>
    <StatusMessage v-if="reloaded">
      Dados atualizados. Revise os campos antes de salvar novamente.
    </StatusMessage>
    <p v-if="statuses.error.value" class="text-xs text-muted" role="status">
      Não foi possível carregar os status. Os demais campos continuam disponíveis.
      <AppButton type="button" @click="statuses.refetch()" variant="ghost">
        Tentar novamente
      </AppButton>
    </p>
    <p
      v-else-if="statuses.data.value && !statuses.data.value.length"
      class="text-xs text-muted"
      role="status"
    >
      Nenhum status está configurado no catálogo. Os demais campos continuam disponíveis.
    </p>
    <div class="grid gap-4 sm:grid-cols-2">
      <FormField v-slot="{ control }" label="Status" name="status_id" :error="error">
        <AppSelect
          v-bind="control"
          v-model="form.status_id"
          :disabled="
            !statuses.data.value?.length ||
            (Boolean(season) && entry?.status?.status === 'Completed')
          "
        >
          <option :value="null">Sem status</option>
          <option v-if="initial.status_id && !statuses.data.value" :value="initial.status_id">
            {{ statusLabel(target?.status?.status) }}
          </option>
          <option v-for="item in statuses.data.value" :key="item.id" :value="item.id">
            {{ statusLabel(item.status) }}
          </option></AppSelect
        > </FormField
      ><FormField v-slot="{ control }" label="Progresso" name="progress" :error="error">
        <AppInput
          v-bind="control"
          v-model.number="form.progress"
          type="number"
          min="0"
          step="1"
          placeholder="Episódios assistidos"
        />
      </FormField>
      <FormField
        v-slot="{ control }"
        label="Nota pessoal"
        name="score"
        :error="error"
        :hint="season ? undefined : 'Sem nota manual, usamos a média das temporadas.'"
      >
        <AppInput
          v-bind="control"
          v-model.number="form.score"
          aria-label="Nota pessoal"
          type="number"
          min="0"
          max="10"
          step="0.1"
          placeholder="0 a 10"
        />
      </FormField>
    </div>
    <TierSelect
      v-model:mode="form.tier_mode"
      v-model:tier="form.tier_id"
      :category="season ? 'anime' : 'franchise'"
      :error="error"
    />
    <FormField
      v-slot="{ control }"
      label="Review"
      name="review"
      :error="error"
      :hint="`${form.review.length}/1000 · Texto diferente cria uma versão. Deixar vazio preserva a review atual.`"
    >
      <AppTextarea
        v-bind="control"
        v-model="form.review"
        aria-label="Review"
        rows="5"
        maxlength="1000"
        placeholder="Sua opinião sobre a obra"
      />
    </FormField>
    <VisibilitySelect
      v-if="!season"
      v-model="form.visibility"
      label="Audiência da lista"
    /><VisibilitySelect
      v-model="form.review_visibility"
      label="Audiência da review"
      @update:model-value="reviewAudienceChosen = true"
    /><VisibilitySelect
      v-model="form.history_visibility"
      label="Audiência do histórico"
      @update:model-value="historyAudienceChosen = true"
    />
    <p class="text-xs text-muted">
      O perfil e a lista também limitam quem pode acessar suas reviews e o histórico.
    </p>
    <label
      v-if="!season"
      class="inline-flex items-center gap-2.5 text-sm font-medium [&>input]:size-4 [&>input]:accent-action"
      ><input v-model="form.favorite" type="checkbox" />Destacar na minha lista</label
    >
    <p
      v-if="!season && numberOrNull(form.status_id) === completed && completed != null"
      class="text-xs text-muted"
    >
      Concluir a franquia exige uma review e marca todas as suas temporadas como concluídas.
    </p>
    <p v-if="entry?.needs_review" class="text-xs text-muted">
      Esta lista antiga está concluída sem review. Você pode editar outros campos ou escrever sua
      review agora.
    </p>
    <p v-if="remaining" class="text-xs text-muted">Aguarde {{ remaining }} segundos.</p>
    <div class="flex flex-wrap items-center gap-3">
      <AppButton type="button" :disabled="busy" @click="emit('cancel')">Cancelar</AppButton
      ><AppButton :disabled="busy || conflict || !canWrite()" variant="primary">
        {{ busy ? 'Salvando…' : 'Salvar' }}
      </AppButton>
    </div>
  </form>
</template>
