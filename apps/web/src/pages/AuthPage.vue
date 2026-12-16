<script setup lang="ts">
import { computed, reactive, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { authApi } from '@/api';
import { useAction } from '@/composables/useAsync';
import { useInstall } from '@/composables/useInstall';
import { useSession } from '@/composables/useSession';
import { ApiError } from '@/lib/http';
import AppTabs from '@/components/ui/AppTabs.vue';
import BaseButton from '@/components/ui/BaseButton.vue';
import FormAlert from '@/components/ui/FormAlert.vue';
import FormField from '@/components/ui/FormField.vue';
import UsernameField from '@/components/social/UsernameField.vue';
import AuthLayout from '@/components/layout/AuthLayout.vue';

type Mode = 'login' | 'register' | 'forgot';
const modes: Record<string, Mode> = { cadastro: 'register', senha: 'forgot' };
const route = useRoute();
const router = useRouter();
const session = useSession();

// O modo fica na URL (?modo=cadastro / ?modo=senha) para os links e o "voltar" funcionarem.
const mode = computed<Mode>({
  get: () => modes[String(route.query.modo)] ?? 'login',
  set: (value) => {
    const modo = Object.keys(modes).find((key) => modes[key] === value);
    void router.replace({ query: { ...route.query, modo } });
  },
});
const tabs = [
  { value: 'login' as const, label: 'Entrar' },
  { value: 'register' as const, label: 'Criar conta' },
];
const copy = {
  login: { title: 'Bem-vindo de volta', subtitle: 'Entre para ver sua biblioteca.' },
  register: { title: 'Crie sua conta', subtitle: 'Comece a montar seu espaço em segundos.' },
  forgot: {
    title: 'Esqueceu a senha?',
    subtitle: 'Informe seu e-mail e enviaremos um link para criar uma nova senha.',
  },
};

const form = reactive({
  name: '',
  username: '',
  email: typeof route.query.email === 'string' ? route.query.email : '',
  password: '',
  password_confirmation: '',
  // O aplicativo instalado é do próprio aparelho; o navegador pode ser de um computador compartilhado.
  remember: useInstall().installed.value,
});

const submit = useAction(async () => {
  if (mode.value === 'login')
    await session.login({
      email: form.email,
      password: form.password,
      remember: form.remember,
    });
  else {
    // A API ainda aceita cadastro sem ele, por causa das versões antigas do site.
    if (!form.username)
      throw new ApiError(422, { errors: { username: ['The username field is required.'] } });
    await session.register({ ...form });
  }
  const redirect = typeof route.query.redirect === 'string' ? route.query.redirect : '/';
  await router.replace(redirect.startsWith('/') && !redirect.startsWith('//') ? redirect : '/');
});

// A API responde igual exista ou não a conta, para não revelar quais e-mails estão cadastrados.
const sentTo = ref('');
const forgot = useAction(async () => {
  await authApi.forgotPassword(form.email.trim());
  sentTo.value = form.email.trim();
});

const action = computed(() => (mode.value === 'forgot' ? forgot : submit));
watch(mode, () => {
  submit.error.value = '';
  submit.fields.value = {};
  forgot.error.value = '';
  forgot.fields.value = {};
  sentTo.value = '';
});

const errorText = computed(() =>
  submit.error.value && mode.value === 'login' && submit.error.value.includes('sessão')
    ? 'E-mail ou senha incorretos.'
    : action.value.error.value,
);
</script>

<template>
  <AuthLayout :title="copy[mode].title" :subtitle="copy[mode].subtitle">
    <AppTabs v-if="mode !== 'forgot'" v-model="mode" :tabs="tabs" />

    <FormAlert v-if="mode === 'forgot' && sentTo" tone="success">
      Se existir uma conta com <strong>{{ sentTo }}</strong>, você vai receber um e-mail com o link
      em alguns minutos. Confira também a caixa de spam.
    </FormAlert>

    <form
      class="flex flex-col gap-5"
      novalidate
      @submit.prevent="mode === 'forgot' ? forgot.run() : submit.run()"
    >
      <FormField
        v-if="mode === 'register'"
        label="Nome"
        for="name"
        :errors="submit.fields.value.name"
      >
        <input id="name" v-model="form.name" class="field" autocomplete="name" required />
      </FormField>
      <UsernameField
        v-if="mode === 'register'"
        id="username"
        v-model="form.username"
        :errors="submit.fields.value.username"
        :submitting="submit.pending.value"
      />
      <FormField label="E-mail" for="email" :errors="action.fields.value.email">
        <input
          id="email"
          v-model="form.email"
          class="field"
          type="email"
          autocomplete="email"
          required
        />
      </FormField>
      <FormField
        v-if="mode !== 'forgot'"
        label="Senha"
        for="password"
        :hint="mode === 'register' ? 'Mínimo de 8 caracteres.' : undefined"
        :errors="submit.fields.value.password"
      >
        <input
          id="password"
          v-model="form.password"
          class="field"
          type="password"
          :autocomplete="mode === 'login' ? 'current-password' : 'new-password'"
          required
        />
        <template v-if="mode === 'login'" #after>
          <button
            type="button"
            class="tap self-end text-xs font-medium text-accent underline-offset-4 hover:underline"
            @click="mode = 'forgot'"
          >
            Esqueci minha senha
          </button>
        </template>
      </FormField>
      <FormField v-if="mode === 'register'" label="Confirmar senha" for="password_confirmation">
        <input
          id="password_confirmation"
          v-model="form.password_confirmation"
          class="field"
          type="password"
          autocomplete="new-password"
          required
        />
      </FormField>

      <label v-if="mode !== 'forgot'" class="flex items-start gap-3 text-sm">
        <input v-model="form.remember" type="checkbox" class="mt-0.5 accent-lime-600" />
        <span>
          Continuar conectado
          <span class="block text-muted">
            Por 60 dias neste aparelho. Não marque em um computador compartilhado.
          </span>
        </span>
      </label>

      <FormAlert v-if="errorText">{{ errorText }}</FormAlert>

      <BaseButton type="submit" class="w-full" :loading="action.pending.value">
        {{
          mode === 'login'
            ? 'Entrar'
            : mode === 'register'
              ? 'Criar conta'
              : sentTo
                ? 'Enviar de novo'
                : 'Enviar link'
        }}
      </BaseButton>

      <button
        v-if="mode === 'forgot'"
        type="button"
        class="tap text-sm text-muted transition-colors hover:text-accent"
        @click="mode = 'login'"
      >
        ← Voltar para o login
      </button>
    </form>
  </AuthLayout>
</template>
