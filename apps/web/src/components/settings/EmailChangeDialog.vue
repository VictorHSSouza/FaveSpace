<script setup lang="ts">
import { reactive, watch } from 'vue';
import { authApi } from '@/api';
import { useAction } from '@/composables/useAsync';
import { useSession } from '@/composables/useSession';
import AppDialog from '@/components/ui/AppDialog.vue';
import BaseButton from '@/components/ui/BaseButton.vue';
import FormAlert from '@/components/ui/FormAlert.vue';
import FormField from '@/components/ui/FormField.vue';

const props = defineProps<{ open: boolean }>();
const emit = defineEmits<{ close: []; saved: [pendingEmail: string] }>();
const { user } = useSession();

const form = reactive({ email: '', current_password: '' });
// A senha não fica na memória da tela depois de fechar.
watch(
  () => props.open,
  () => Object.assign(form, { email: '', current_password: '' }),
);

const save = useAction(async () => (await authApi.changeEmail({ ...form })).pending_email);
async function submit() {
  const pending = await save.run();
  if (!pending) return;
  if (user.value) user.value = { ...user.value, pending_email: pending };
  emit('saved', pending);
}
</script>

<template>
  <AppDialog :open="open" title="Trocar e-mail" class="max-w-md" @close="emit('close')">
    <form v-if="open" class="flex flex-col gap-5" novalidate @submit.prevent="submit">
      <p class="text-sm text-muted">
        Vamos mandar um link para o endereço novo. Ele só passa a valer depois que você abrir o
        link; até lá, <strong class="text-ink-strong">{{ user?.email }}</strong> continua valendo.
      </p>
      <!-- Para o gerenciador de senhas saber de qual conta é a senha. -->
      <input
        type="text"
        autocomplete="username"
        :value="user?.email"
        class="hidden"
        readonly
        tabindex="-1"
        aria-hidden="true"
      />
      <FormField label="E-mail novo" for="new-email" :errors="save.fields.value.email">
        <input
          id="new-email"
          v-model="form.email"
          class="field"
          type="email"
          autocomplete="email"
          required
        />
      </FormField>
      <FormField label="Senha" for="email-password" :errors="save.fields.value.current_password">
        <input
          id="email-password"
          v-model="form.current_password"
          class="field"
          type="password"
          autocomplete="current-password"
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
          :disabled="!form.email.trim() || !form.current_password"
          :loading="save.pending.value"
        >
          Enviar link
        </BaseButton>
      </div>
    </form>
  </AppDialog>
</template>
