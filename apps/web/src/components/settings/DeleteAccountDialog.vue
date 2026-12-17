<script setup lang="ts">
import { computed, reactive, watch } from 'vue';
import { useAction } from '@/composables/useAsync';
import { useSession } from '@/composables/useSession';
import AppDialog from '@/components/ui/AppDialog.vue';
import BaseButton from '@/components/ui/BaseButton.vue';
import FormAlert from '@/components/ui/FormAlert.vue';
import FormField from '@/components/ui/FormField.vue';

const PHRASE = 'excluir minha conta';
const props = defineProps<{ open: boolean }>();
const emit = defineEmits<{ close: []; deleted: [deletesAt: string] }>();
const { user, requestDeletion } = useSession();

const form = reactive({ current_password: '', confirmation: '' });
// A senha não fica na memória da tela depois de fechar.
watch(
  () => props.open,
  () => Object.assign(form, { current_password: '', confirmation: '' }),
);
const typed = computed(() => form.confirmation.trim().toLowerCase() === PHRASE);

const remove = useAction(async () => (await requestDeletion({ ...form })).deletes_at);
async function submit() {
  const deletesAt = await remove.run();
  if (deletesAt) emit('deleted', deletesAt);
}
</script>

<template>
  <AppDialog :open="open" title="Excluir conta" class="max-w-md" @close="emit('close')">
    <form v-if="open" class="flex flex-col gap-5" novalidate @submit.prevent="submit">
      <div class="flex flex-col gap-2 text-sm text-muted">
        <p>
          Sua conta some na hora para as outras pessoas e sai de todos os aparelhos. Depois de
          <strong class="text-ink-strong">30 dias</strong>, ela é apagada de vez: biblioteca,
          resenhas, comentários, tier lists, coleções e foto.
        </p>
        <p>As mensagens que você enviou continuam com quem as recebeu, como "Conta excluída".</p>
        <p>Mudou de ideia? É só entrar de novo antes do prazo.</p>
      </div>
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
      <FormField label="Senha" for="delete-password" :errors="remove.fields.value.current_password">
        <input
          id="delete-password"
          v-model="form.current_password"
          class="field"
          type="password"
          autocomplete="current-password"
          required
        />
      </FormField>
      <FormField
        :label="`Digite “${PHRASE}” para confirmar`"
        for="delete-confirmation"
        :errors="remove.fields.value.confirmation"
      >
        <input
          id="delete-confirmation"
          v-model="form.confirmation"
          class="field"
          autocomplete="off"
          autocapitalize="off"
          spellcheck="false"
          required
        />
      </FormField>
      <FormAlert v-if="remove.error.value && !Object.keys(remove.fields.value).length">
        {{ remove.error.value }}
      </FormAlert>
      <div class="flex justify-end gap-2">
        <BaseButton variant="ghost" @click="emit('close')">Cancelar</BaseButton>
        <BaseButton
          type="submit"
          variant="danger"
          :disabled="!typed || !form.current_password"
          :loading="remove.pending.value"
        >
          Excluir conta
        </BaseButton>
      </div>
    </form>
  </AppDialog>
</template>
