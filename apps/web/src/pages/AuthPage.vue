<script setup lang="ts">
import { computed, reactive, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { authApi } from '@/api';
import { useAction } from '@/composables/useAsync';
import { useInstall } from '@/composables/useInstall';
import { useLegal } from '@/composables/useLegal';
import { useSession } from '@/composables/useSession';
import { useToast } from '@/composables/useToast';
import { ApiError } from '@/lib/http';
import AppIcon from '@/components/ui/AppIcon.vue';
import BaseButton from '@/components/ui/BaseButton.vue';
import FormAlert from '@/components/ui/FormAlert.vue';
import FormField from '@/components/ui/FormField.vue';
import UsernameField from '@/components/social/UsernameField.vue';
import AuthLayout from '@/components/layout/AuthLayout.vue';
import GoogleButton from '@/components/auth/GoogleButton.vue';
import GoogleSignup from '@/components/auth/GoogleSignup.vue';
import { useAuthProviders } from '@/composables/useAuthProviders';
import { googleMessages } from '@/lib/google';

type Mode = 'login' | 'register' | 'forgot' | 'google';
const modes: Record<string, Mode> = { cadastro: 'register', senha: 'forgot', google: 'google' };
const route = useRoute();
const router = useRouter();
const session = useSession();
const toast = useToast();

// O modo fica na URL (?modo=cadastro / ?modo=senha) para os links e o "voltar" funcionarem.
const mode = computed<Mode>({
  get: () => modes[String(route.query.modo)] ?? 'login',
  set: (value) => {
    const modo = Object.keys(modes).find((key) => modes[key] === value);
    void router.replace({ query: { ...route.query, modo } });
  },
});
const showPassword = ref(false);
const copy = {
  login: { title: 'Bem-vindo de volta', subtitle: 'Entre para ver sua biblioteca.' },
  register: { title: 'Crie sua conta', subtitle: 'Comece a montar seu espaço em segundos.' },
  forgot: {
    title: 'Esqueceu a senha?',
    subtitle: 'Informe seu e-mail e enviaremos um link para criar uma nova senha.',
  },
  google: {
    title: 'Falta pouco',
    subtitle: 'Escolha seu nome de usuário para criar a conta com o Google.',
  },
};
const providers = useAuthProviders();
// Voltou do Google com um aviso (?google=cancelado, nao-confirmado…).
const googleNotice = computed(() => googleMessages[String(route.query.google)] ?? '');

const form = reactive({
  name: '',
  username: '',
  email: typeof route.query.email === 'string' ? route.query.email : '',
  password: '',
  password_confirmation: '',
  // O aplicativo instalado é do próprio aparelho; o navegador pode ser de um computador compartilhado.
  remember: useInstall().installed.value,
  // Uma caixa só: a idade mínima e o aceite dos Termos e da Privacidade.
  terms: false,
});
const legal = useLegal();

// Entrar aceita o nome de usuário; o cadastro e a recuperação só levam o que for e-mail.
const looksLikeEmail = (value: string) => value.trim().replace(/^@/, '').includes('@');

const submit = useAction(async () => {
  if (mode.value === 'login') {
    // `email` junto mantém o login por e-mail com a API anterior (durante um deploy, por exemplo).
    const login = form.email.trim();
    const { deletionCancelled } = await session.login({
      login,
      ...(looksLikeEmail(login) ? { email: login } : {}),
      password: form.password,
      remember: form.remember,
    });
    if (deletionCancelled)
      toast.success('Que bom que você voltou! A exclusão da sua conta foi cancelada.');
  } else {
    // A API ainda aceita cadastro sem ele, por causa das versões antigas do site.
    if (!form.username)
      throw new ApiError(422, { errors: { username: ['The username field is required.'] } });
    if (!form.terms) throw new ApiError(422, { errors: { terms: [termsError] } });
    const { terms, ...fields } = form;
    await session.register({ ...fields, accept_terms: terms, minimum_age: terms });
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
watch(mode, (next) => {
  if (next !== 'login' && !looksLikeEmail(form.email)) form.email = '';
  submit.error.value = '';
  submit.fields.value = {};
  forgot.error.value = '';
  forgot.fields.value = {};
  sentTo.value = '';
});

const termsError = 'Para criar a conta, confirme a idade e aceite os termos.';
const termsErrors = computed(() => {
  const fields = submit.fields.value;
  return fields.terms ?? (fields.accept_terms || fields.minimum_age ? [termsError] : undefined);
});
watch(
  () => form.terms,
  () => {
    delete submit.fields.value.terms;
  },
);

const errorText = computed(() =>
  submit.error.value && mode.value === 'login' && submit.error.value.includes('sessão')
    ? 'E-mail, nome de usuário ou senha incorretos.'
    : action.value.error.value,
);
</script>

<template>
  <AuthLayout :title="copy[mode].title" :subtitle="copy[mode].subtitle">
    <FormAlert v-if="mode === 'forgot' && sentTo" tone="success">
      Se existir uma conta com <strong>{{ sentTo }}</strong>, você vai receber um e-mail com o link
      em alguns minutos. Confira também a caixa de spam.
    </FormAlert>

    <FormAlert v-if="googleNotice && mode !== 'google'">{{ googleNotice }}</FormAlert>

    <GoogleSignup v-if="mode === 'google'" />

    <template v-else-if="providers?.google && mode !== 'forgot'">
      <GoogleButton
        class="w-full"
        :label="mode === 'login' ? 'Entrar com o Google' : 'Criar conta com o Google'"
      />
      <div class="flex items-center gap-3 text-xs text-muted" aria-hidden="true">
        <span class="h-px flex-1 bg-line" />
        ou com e-mail
        <span class="h-px flex-1 bg-line" />
      </div>
    </template>

    <form
      v-if="mode !== 'google'"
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
      <FormField
        :label="mode === 'login' ? 'E-mail ou nome de usuário' : 'E-mail'"
        for="email"
        :errors="action.fields.value[mode === 'login' ? 'login' : 'email']"
      >
        <div class="relative">
          <AppIcon
            :name="mode === 'login' ? 'user' : 'mail'"
            class="pointer-events-none absolute top-1/2 left-3 size-5 -translate-y-1/2 text-muted"
          />
          <input
            id="email"
            v-model="form.email"
            class="field pl-10"
            :type="mode === 'login' ? 'text' : 'email'"
            :autocomplete="mode === 'login' ? 'username' : 'email'"
            autocapitalize="none"
            spellcheck="false"
            :placeholder="mode === 'login' ? 'Seu e-mail ou @usuário' : 'Seu e-mail'"
            required
          />
        </div>
      </FormField>
      <FormField
        v-if="mode !== 'forgot'"
        label="Senha"
        for="password"
        :hint="mode === 'register' ? 'Mínimo de 8 caracteres.' : undefined"
        :errors="submit.fields.value.password"
      >
        <div class="relative">
          <AppIcon
            name="lock"
            class="pointer-events-none absolute top-1/2 left-3 size-5 -translate-y-1/2 text-muted"
          />
          <input
            id="password"
            v-model="form.password"
            class="field px-10"
            :type="showPassword ? 'text' : 'password'"
            :autocomplete="mode === 'login' ? 'current-password' : 'new-password'"
            placeholder="Sua senha"
            required
          />
          <button
            type="button"
            class="absolute top-1/2 right-1 grid size-9 -translate-y-1/2 place-items-center rounded-md text-muted focus-ring hover:text-ink"
            :aria-label="showPassword ? 'Esconder senha' : 'Mostrar senha'"
            :aria-pressed="showPassword"
            @click="showPassword = !showPassword"
          >
            <AppIcon :name="showPassword ? 'eyeSlash' : 'eye'" class="size-5" />
          </button>
        </div>
      </FormField>
      <FormField v-if="mode === 'register'" label="Confirmar senha" for="password_confirmation">
        <input
          id="password_confirmation"
          v-model="form.password_confirmation"
          class="field"
          :type="showPassword ? 'text' : 'password'"
          autocomplete="new-password"
          required
        />
      </FormField>

      <label v-if="mode !== 'forgot'" class="flex items-start gap-3 text-sm">
        <input v-model="form.remember" type="checkbox" class="mt-0.5 accent-brand-600" />
        <span>
          Continuar conectado
          <span class="block text-muted">
            Por 60 dias neste aparelho. Não marque em um computador compartilhado.
          </span>
        </span>
      </label>

      <div v-if="mode === 'register'" class="flex flex-col gap-1.5">
        <label class="flex items-start gap-3 text-sm">
          <input
            v-model="form.terms"
            type="checkbox"
            class="mt-0.5 accent-brand-600"
            :aria-invalid="!!termsErrors"
            aria-describedby="terms-error"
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
        <p v-if="termsErrors" id="terms-error" class="text-xs text-red-600 dark:text-red-400">
          {{ termsErrors[0] }}
        </p>
      </div>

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
        v-if="mode === 'login'"
        type="button"
        class="tap self-center text-sm font-medium text-accent underline-offset-4 hover:underline"
        @click="mode = 'forgot'"
      >
        Esqueci minha senha
      </button>
      <button
        v-else-if="mode === 'forgot'"
        type="button"
        class="tap self-center text-sm text-muted transition-colors hover:text-accent"
        @click="mode = 'login'"
      >
        ← Voltar para o login
      </button>
    </form>

    <!-- Fora do formulário: troca de tela, não envia nada. -->
    <BaseButton
      v-if="mode === 'login' || mode === 'register'"
      variant="outline"
      class="-mt-2 w-full"
      @click="mode = mode === 'login' ? 'register' : 'login'"
    >
      {{ mode === 'login' ? 'Criar conta' : 'Já tenho conta' }}
    </BaseButton>
    <nav class="-mt-2 flex justify-center gap-6 text-xs text-muted" aria-label="Documentos">
      <RouterLink :to="{ name: 'legal-terms' }" class="tap hover:text-accent"
        >Termos de uso</RouterLink
      >
      <RouterLink :to="{ name: 'legal-privacy' }" class="tap hover:text-accent"
        >Privacidade</RouterLink
      >
    </nav>
  </AuthLayout>
</template>
