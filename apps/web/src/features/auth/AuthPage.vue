<script setup lang="ts">
import { computed, reactive, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { authenticate, clearSession, currentUser, logout, restoreSession } from './session';
import { csrf, send } from '../../lib/http';
import { internalRedirect } from '../../app/router';
import { useAction } from '../../lib/action';
import FieldErrors from '../../components/ui/FieldErrors.vue';
const route = useRoute(),
  router = useRouter();
const kind = computed(() => route.path.slice(1));
const titles: Record<string, string> = {
  entrar: 'Entrar',
  cadastro: 'Criar conta',
  'recuperar-senha': 'Recuperar senha',
  'reset-password': 'Definir nova senha',
  'verificar-email': 'Verificar e-mail',
  conexao: 'Não foi possível conectar',
};
const form = reactive({
  name: '',
  email: String(route.query.email || ''),
  password: '',
  password_confirmation: '',
});
const feedback = ref('');
const { busy, error, remaining, run } = useAction();
watch(kind, () => {
  form.password = '';
  form.password_confirmation = '';
  feedback.value = '';
  error.value = undefined;
});
async function submit() {
  await run(async () => {
    feedback.value = '';
    if (kind.value === 'entrar' || kind.value === 'cadastro') {
      await authenticate(kind.value === 'entrar' ? '/login' : '/register', { ...form });
      form.password = '';
      form.password_confirmation = '';
      await router.replace(
        kind.value === 'cadastro' ? '/verificar-email' : internalRedirect(route.query.redirect),
      );
    } else if (kind.value === 'recuperar-senha') {
      await csrf();
      await send('post', '/password/forgot', { email: form.email });
      feedback.value =
        'Se essa conta existir, enviaremos um link de recuperação para o e-mail informado.';
    } else if (kind.value === 'reset-password') {
      await csrf();
      await send('post', '/password/reset', {
        email: form.email,
        token: String(route.query.token || ''),
        password: form.password,
        password_confirmation: form.password_confirmation,
      });
      clearSession();
      form.password = '';
      form.password_confirmation = '';
      feedback.value = 'Senha alterada. Entre novamente.';
    } else if (kind.value === 'conexao') {
      await restoreSession(true);
      await router.replace(internalRedirect(route.query.redirect));
    }
  });
}
async function resend() {
  await run(async () => {
    await send('post', '/email/verification-notification');
    feedback.value = 'Se necessário, enviamos um novo link. Confira também a pasta de spam.';
  });
}
async function checkEmail() {
  await run(async () => {
    await restoreSession(true);
    feedback.value = currentUser.value?.email_verified_at
      ? 'E-mail verificado.'
      : 'O e-mail ainda não foi verificado. Abra o link recebido e tente novamente.';
    if (currentUser.value?.email_verified_at) await router.replace('/inicio');
  });
}
async function leave() {
  await run(async () => {
    await logout();
    await router.replace('/entrar');
  });
}
</script>
<template>
  <main id="main" class="auth-page" tabindex="-1">
    <RouterLink class="wordmark" to="/inicio">favespace<span>.</span></RouterLink>
    <h1>{{ titles[kind] }}</h1>
    <p v-if="kind === 'entrar'">Entre para acompanhar sua lista e as pessoas que você segue.</p>
    <p v-else-if="kind === 'cadastro'">
      Crie sua conta para acompanhar animes e compartilhar reviews.
    </p>
    <FieldErrors :error="error" />
    <p v-if="feedback" class="notice" role="status">{{ feedback }}</p>
    <template v-if="kind === 'verificar-email'"
      ><p class="body-text">
        Abra o link de verificação enviado ao seu e-mail. Depois, volte e confira a verificação.
      </p>
      <div v-if="currentUser" class="stack" style="margin-top: 20px">
        <button class="button primary" :disabled="busy" @click="checkEmail">
          Já verifiquei meu e-mail</button
        ><button :disabled="busy" @click="resend">Reenviar link</button
        ><RouterLink class="text-button" to="/explorar">Explorar enquanto isso</RouterLink
        ><button class="text-button" :disabled="busy" @click="leave">Sair da conta</button>
      </div>
      <RouterLink v-else class="text-button" to="/entrar"
        >Entre para reenviar o link</RouterLink
      ></template
    >
    <form v-else class="stack" @submit.prevent="submit">
      <label v-if="kind === 'cadastro'"
        >Nome<input v-model="form.name" autocomplete="name" required maxlength="255" /><FieldErrors
          :error="error"
          field="name" /></label
      ><label v-if="kind !== 'conexao'"
        >E-mail<input
          v-model="form.email"
          type="email"
          autocomplete="email"
          required
          maxlength="255" /><FieldErrors :error="error" field="email" /></label
      ><label v-if="['entrar', 'cadastro', 'reset-password'].includes(kind)"
        >Senha<input
          v-model="form.password"
          type="password"
          :autocomplete="kind === 'entrar' ? 'current-password' : 'new-password'"
          required
          :minlength="kind === 'entrar' ? undefined : 8" /><FieldErrors
          :error="error"
          field="password" /></label
      ><label v-if="['cadastro', 'reset-password'].includes(kind)"
        >Confirme a senha<input
          v-model="form.password_confirmation"
          type="password"
          autocomplete="new-password"
          required
          minlength="8" /><FieldErrors :error="error" field="password_confirmation" /></label
      ><button
        class="button primary"
        :disabled="busy || (kind === 'reset-password' && !route.query.token)"
      >
        {{
          busy
            ? 'Aguarde…'
            : kind === 'entrar'
              ? 'Entrar'
              : kind === 'cadastro'
                ? 'Criar conta'
                : kind === 'conexao'
                  ? 'Tentar novamente'
                  : kind === 'recuperar-senha'
                    ? 'Enviar link'
                    : 'Salvar senha'
        }}
      </button>
      <p v-if="kind === 'reset-password' && !route.query.token" class="field-error">
        O link está incompleto. Solicite uma nova recuperação de senha.
      </p>
    </form>
    <p v-if="remaining" class="muted small" role="status">
      Tente novamente em {{ remaining }} segundos.
    </p>
    <div class="auth-links">
      <RouterLink v-if="kind !== 'entrar'" to="/entrar">Entrar</RouterLink
      ><RouterLink v-if="kind === 'entrar'" to="/cadastro">Criar conta</RouterLink
      ><RouterLink
        v-if="kind !== 'recuperar-senha' && kind !== 'verificar-email'"
        to="/recuperar-senha"
        >Recuperar senha</RouterLink
      >
    </div>
  </main>
</template>
