<script setup lang="ts">
import { reactive, watch } from 'vue';
import { useRouter } from 'vue-router';
import { authApi } from '@/api';
import { useAction, useAsync } from '@/composables/useAsync';
import { useLegal } from '@/composables/useLegal';
import { useSession } from '@/composables/useSession';
import { ApiError } from '@/lib/http';
import BaseButton from '@/components/ui/BaseButton.vue';
import FormAlert from '@/components/ui/FormAlert.vue';
import FormField from '@/components/ui/FormField.vue';
import UsernameField from '@/components/social/UsernameField.vue';
import GoogleButton from './GoogleButton.vue';

/**
 * Volta do Google sem conta no FaveSpace: falta o nome de usuário e o aceite dos termos. O e-mail
 * vem confirmado pelo Google, então a conta nasce pronta para usar.
 */
const router = useRouter();
const session = useSession();
const legal = useLegal();

const pending = useAsync(() => authApi.googlePending());
const form = reactive({ name: '', username: '', terms: false });
watch(
  () => pending.data.value,
  (data) => {
    if (data && !form.name) form.name = data.name;
  },
);
const expired = () => pending.error.value && !pending.data.value;

const termsError = 'Para criar a conta, confirme a idade e aceite os termos.';
const submit = useAction(async () => {
  if (!form.username)
    throw new ApiError(422, { errors: { username: ['The username field is required.'] } });
  if (!form.terms) throw new ApiError(422, { errors: { terms: [termsError] } });
  await session.googleRegister({
    name: form.name.trim(),
    username: form.username,
    accept_terms: true,
    minimum_age: true,
  });
  await router.replace('/');
});
</script>

<template>
  <div v-if="pending.loading.value && !pending.data.value" class="h-40" aria-busy="true" />
  <div v-else-if="expired()" class="flex flex-col gap-4">
    <FormAlert>
      O tempo para terminar o cadastro acabou. Volte ao Google para começar de novo.
    </FormAlert>
    <GoogleButton class="w-full" />
  </div>
  <form
    v-else-if="pending.data.value"
    class="flex flex-col gap-5"
    novalidate
    @submit.prevent="submit.run()"
  >
    <p class="text-sm text-muted">
      Conta Google:
      <strong class="break-all text-ink-strong">{{ pending.data.value.email }}</strong>
    </p>
    <FormField label="Nome" for="google-name" :errors="submit.fields.value.name">
      <input id="google-name" v-model="form.name" class="field" autocomplete="name" required />
    </FormField>
    <UsernameField
      id="google-username"
      v-model="form.username"
      :errors="submit.fields.value.username"
      :submitting="submit.pending.value"
    />
    <div class="flex flex-col gap-1.5">
      <label class="flex items-start gap-3 text-sm">
        <input
          v-model="form.terms"
          type="checkbox"
          class="mt-0.5 accent-brand-600"
          :aria-invalid="!!submit.fields.value.terms"
          aria-describedby="google-terms-error"
        />
        <span>
          Tenho {{ legal?.minimum_age ?? 13 }} anos ou mais e aceito os
          <RouterLink
            :to="{ name: 'legal-terms' }"
            target="_blank"
            class="tap font-medium text-accent underline underline-offset-4"
          >
            Termos de uso</RouterLink
          >
          e a
          <RouterLink
            :to="{ name: 'legal-privacy' }"
            target="_blank"
            class="tap font-medium text-accent underline underline-offset-4"
          >
            Política de privacidade</RouterLink
          >.
        </span>
      </label>
      <p
        v-if="submit.fields.value.terms"
        id="google-terms-error"
        class="text-xs text-red-600 dark:text-red-400"
      >
        {{ submit.fields.value.terms[0] }}
      </p>
    </div>
    <FormAlert v-if="submit.error.value && !Object.keys(submit.fields.value).length">
      {{ submit.error.value }}
    </FormAlert>
    <FormAlert v-else-if="submit.fields.value.email">
      Este e-mail acabou de ganhar uma conta. Entre com ela pela tela de entrar.
    </FormAlert>
    <BaseButton type="submit" class="w-full" :loading="submit.pending.value">
      Criar conta
    </BaseButton>
    <RouterLink
      :to="{ name: 'auth' }"
      class="tap self-center text-sm text-muted transition-colors hover:text-accent"
    >
      ← Voltar para o login
    </RouterLink>
  </form>
</template>
