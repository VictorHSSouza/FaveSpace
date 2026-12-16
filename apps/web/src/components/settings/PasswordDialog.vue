<script setup lang="ts">
import { reactive, watch } from 'vue';
import { useAction } from '@/composables/useAsync';
import { useSession } from '@/composables/useSession';
import AppDialog from '@/components/ui/AppDialog.vue';
import BaseButton from '@/components/ui/BaseButton.vue';
import FormAlert from '@/components/ui/FormAlert.vue';
import FormField from '@/components/ui/FormField.vue';

const props = defineProps<{ open: boolean }>();
const emit = defineEmits<{ close: []; changed: [] }>();
const { user, changePassword } = useSession();

const form = reactive({ current_password: '', password: '', password_confirmation: '' });
// As senhas não ficam na memória da tela depois de fechar.
watch(
  () => props.open,
  () => Object.assign(form, { current_password: '', password: '', password_confirmation: '' }),
);

const save = useAction(async () => {
  await changePassword({ ...form });
  return true;
});
async function submit() {
  if (await save.run()) emit('changed');
}
</script>

<template>
  <AppDialog :open="open" title="Trocar senha" class="max-w-md" @close="emit('close')">
    <form v-if="open" class="flex flex-col gap-5" novalidate @submit.prevent="submit">
      <p class="text-sm text-muted">
        Por segurança, sua conta sai de todos os aparelhos. Depois, entre com a senha nova.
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
        label="Senha atual"
        for="current-password"
        :errors="save.fields.value.current_password"
      >
        <input
          id="current-password"
          v-model="form.current_password"
          class="field"
          type="password"
          autocomplete="current-password"
          required
        />
      </FormField>
      <FormField
        label="Nova senha"
        for="new-password"
        hint="Pelo menos 8 caracteres."
        :errors="save.fields.value.password"
      >
        <input
          id="new-password"
          v-model="form.password"
          class="field"
          type="password"
          autocomplete="new-password"
          minlength="8"
          required
        />
      </FormField>
      <FormField label="Confirmar nova senha" for="new-password-confirmation">
        <input
          id="new-password-confirmation"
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
        <BaseButton type="submit" :loading="save.pending.value">Trocar senha</BaseButton>
      </div>
    </form>
  </AppDialog>
</template>
