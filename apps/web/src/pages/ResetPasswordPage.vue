<script setup lang="ts">
import { computed, reactive } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { authApi } from '@/api';
import { useAction } from '@/composables/useAsync';
import { useSession } from '@/composables/useSession';
import { useToast } from '@/composables/useToast';
import BaseButton from '@/components/ui/BaseButton.vue';
import FormAlert from '@/components/ui/FormAlert.vue';
import FormField from '@/components/ui/FormField.vue';
import AuthLayout from '@/components/layout/AuthLayout.vue';

// Aberta pelo link do e-mail: /redefinir-senha?token=…&email=…
const route = useRoute();
const router = useRouter();
const session = useSession();
const toast = useToast();

const token = typeof route.query.token === 'string' ? route.query.token : '';
const form = reactive({
  email: typeof route.query.email === 'string' ? route.query.email : '',
  password: '',
  password_confirmation: '',
});

const reset = useAction(async () => {
  await authApi.resetPassword({ ...form, email: form.email.trim(), token });
  // A API encerra todas as sessões da conta ao trocar a senha.
  session.clear();
  toast.success('Senha redefinida. Entre com a nova senha.');
  await router.replace({ name: 'auth', query: { email: form.email.trim() } });
});

/** Token inválido/expirado não tem campo na tela: vira a mensagem geral com o link para pedir outro. */
const expired = computed(() => !token || !!reset.fields.value.token);
</script>

<template>
  <AuthLayout title="Crie uma nova senha" subtitle="Escolha uma senha com pelo menos 8 caracteres.">
    <FormAlert v-if="expired">
      {{ token ? 'Este link é inválido ou expirou.' : 'O link de redefinição está incompleto.' }}
      <RouterLink
        :to="{ name: 'auth', query: { modo: 'senha', email: form.email || undefined } }"
        class="font-semibold underline underline-offset-4"
      >
        Pedir um novo link
      </RouterLink>
    </FormAlert>

    <form v-else class="flex flex-col gap-5" novalidate @submit.prevent="reset.run()">
      <FormField label="E-mail" for="email" :errors="reset.fields.value.email">
        <input
          id="email"
          v-model="form.email"
          class="field"
          type="email"
          autocomplete="username"
          required
        />
      </FormField>
      <FormField label="Nova senha" for="password" :errors="reset.fields.value.password">
        <input
          id="password"
          v-model="form.password"
          class="field"
          type="password"
          autocomplete="new-password"
          minlength="8"
          required
        />
      </FormField>
      <FormField label="Confirmar nova senha" for="password_confirmation">
        <input
          id="password_confirmation"
          v-model="form.password_confirmation"
          class="field"
          type="password"
          autocomplete="new-password"
          required
        />
      </FormField>

      <FormAlert v-if="reset.error.value && !Object.keys(reset.fields.value).length">
        {{ reset.error.value }}
      </FormAlert>

      <BaseButton type="submit" class="w-full" :loading="reset.pending.value">
        Salvar nova senha
      </BaseButton>
      <RouterLink
        :to="{ name: 'auth' }"
        class="tap text-center text-sm text-muted transition-colors hover:text-accent"
      >
        ← Voltar para o login
      </RouterLink>
    </form>
  </AuthLayout>
</template>
