<script setup lang="ts">
import { reactive, watch } from 'vue';
import { authApi } from '@/api';
import { useAction } from '@/composables/useAsync';
import { useSession } from '@/composables/useSession';
import AppDialog from '@/components/ui/AppDialog.vue';
import BaseButton from '@/components/ui/BaseButton.vue';
import FormAlert from '@/components/ui/FormAlert.vue';
import FormField from '@/components/ui/FormField.vue';

/** Conta criada pelo Google: cria a primeira senha, sem pedir uma atual que ninguém conhece. */
const props = defineProps<{ open: boolean }>();
const emit = defineEmits<{ close: []; created: [] }>();
const { user } = useSession();

const form = reactive({ password: '', password_confirmation: '' });
watch(
  () => props.open,
  () => Object.assign(form, { password: '', password_confirmation: '' }),
);

const save = useAction(async () => {
  await authApi.createPassword({ ...form });
  if (user.value) user.value = { ...user.value, has_password: true };
  return true;
});
async function submit() {
  if (await save.run()) emit('created');
}
</script>

<template>
  <AppDialog :open="open" title="Criar senha" class="max-w-md" @close="emit('close')">
    <form v-if="open" class="flex flex-col gap-5" novalidate @submit.prevent="submit">
      <p class="text-sm text-muted">
        Com uma senha, você também entra com o e-mail ou o nome de usuário, sem o Google.
      </p>
      <!-- Para o gerenciador de senhas saber de qual conta é a senha nova. -->
      <input
        type="text"
        autocomplete="username"
        :value="user?.email"
        class="hidden"
        readonly
        tabindex="-1"
        aria-hidden="true"
      />
      <FormField
        label="Senha"
        for="create-password"
        hint="Mínimo de 8 caracteres."
        :errors="save.fields.value.password"
      >
        <input
          id="create-password"
          v-model="form.password"
          class="field"
          type="password"
          autocomplete="new-password"
          required
        />
      </FormField>
      <FormField label="Confirmar senha" for="create-password-confirmation">
        <input
          id="create-password-confirmation"
          v-model="form.password_confirmation"
          class="field"
          type="password"
          autocomplete="new-password"
          required
        />
      </FormField>
      <FormAlert v-if="save.error.value && !Object.keys(save.fields.value).length">
        {{ save.error.value }}
      </FormAlert>
      <div class="flex justify-end gap-2">
        <BaseButton variant="ghost" @click="emit('close')">Cancelar</BaseButton>
        <BaseButton
          type="submit"
          :disabled="!form.password || !form.password_confirmation"
          :loading="save.pending.value"
        >
          Criar senha
        </BaseButton>
      </div>
    </form>
  </AppDialog>
</template>
