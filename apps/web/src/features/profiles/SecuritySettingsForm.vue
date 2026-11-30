<script setup lang="ts">
import type { useSettings } from './useSettings';
import AppButton from '../../components/ui/AppButton.vue';
import AppInput from '../../components/ui/AppInput.vue';
import FormField from '../../components/ui/FormField.vue';
const password = defineModel<ReturnType<typeof useSettings>['password']>({ required: true });
defineProps<{ busy: boolean; error?: unknown }>();
defineEmits<{ changePassword: []; logoutAll: [] }>();
</script>
<template>
  <section class="flex flex-col gap-5 py-6">
    <h2 class="text-xl font-semibold">Alterar senha</h2>
    <p class="text-xs text-muted">
      Trocar a senha encerra todos os acessos, incluindo esta sessão.
    </p>
    <form class="flex flex-col gap-5" @submit.prevent="$emit('changePassword')">
      <FormField v-slot="{ control }" label="Senha atual" name="current_password" :error="error">
        <AppInput
          v-bind="control"
          v-model="password.current_password"
          type="password"
          required
          autocomplete="current-password"
        />
      </FormField>
      <FormField v-slot="{ control }" label="Nova senha" name="password" :error="error">
        <AppInput
          v-bind="control"
          v-model="password.password"
          type="password"
          required
          minlength="8"
          autocomplete="new-password"
        />
      </FormField>
      <FormField
        v-slot="{ control }"
        label="Confirme a nova senha"
        name="password_confirmation"
        :error="error"
      >
        <AppInput
          v-bind="control"
          v-model="password.password_confirmation"
          type="password"
          required
          minlength="8"
          autocomplete="new-password"
        />
      </FormField>
      <AppButton type="submit" variant="primary" :loading="busy">Alterar senha</AppButton>
    </form>
    <h2 class="text-xl font-semibold">Todos os dispositivos</h2>
    <AppButton type="button" variant="danger" :disabled="busy" @click="$emit('logoutAll')"
      >Encerrar todas as sessões</AppButton
    >
  </section>
</template>
