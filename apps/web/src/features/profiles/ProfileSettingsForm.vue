<script setup lang="ts">
import type { useSettings } from './useSettings';
import { canWrite } from '../auth/session';
import { profileLabels } from './privacy';
import AppButton from '../../components/ui/AppButton.vue';
import AppInput from '../../components/ui/AppInput.vue';
import AppSelect from '../../components/ui/AppSelect.vue';
import AppTextarea from '../../components/ui/AppTextarea.vue';
import FormField from '../../components/ui/FormField.vue';
const form = defineModel<ReturnType<typeof useSettings>['form']>({ required: true });
defineProps<{ busy: boolean; error?: unknown }>();
defineEmits<{ save: [] }>();
</script>
<template>
  <form class="flex flex-col gap-5 py-6" @submit.prevent="$emit('save')">
    <FormField v-slot="{ control }" label="Nome" name="name" :error="error">
      <AppInput v-bind="control" v-model="form.name" required maxlength="255" autocomplete="name" />
    </FormField>
    <FormField v-slot="{ control }" label="Nome de usuário" name="username" :error="error">
      <AppInput v-bind="control" v-model="form.username" maxlength="50" autocomplete="username" />
    </FormField>
    <FormField v-slot="{ control }" label="Bio" name="bio" :error="error">
      <AppTextarea v-bind="control" v-model="form.bio" rows="4" maxlength="500" />
    </FormField>
    <FormField v-slot="{ control }" label="URL do avatar" name="avatar" :error="error">
      <AppInput
        v-bind="control"
        v-model="form.avatar"
        type="url"
        maxlength="255"
        placeholder="Endereço da imagem"
      />
    </FormField>
    <FormField v-slot="{ control }" label="Privacidade do perfil" name="visibility" :error="error">
      <AppSelect v-bind="control" v-model="form.visibility">
        <option v-for="(label, audience) in profileLabels" :key="audience" :value="audience">
          {{ label }}
        </option>
      </AppSelect>
    </FormField>
    <p class="text-xs text-muted">
      Perfis privados exigem aprovação para seguir. Alterar a privacidade também converte as
      audiências Público e Seguidores do seu conteúdo.
    </p>
    <AppButton type="submit" variant="primary" :loading="busy" :disabled="!canWrite()"
      >Salvar perfil</AppButton
    >
  </form>
</template>
