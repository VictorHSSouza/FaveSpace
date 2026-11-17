import * as api from './api';
import { computed, reactive, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { authenticate, clearSession, currentUser, logout, restoreSession } from './session';
import { internalRedirect } from '../../app/router';
import { useAction } from '../../lib/action';
export function useAuthForm() {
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
        await api.requestPasswordReset(form.email);
        feedback.value =
          'Se essa conta existir, enviaremos um link de recuperação para o e-mail informado.';
      } else if (kind.value === 'reset-password') {
        await api.resetPassword({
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
      await api.resendVerification();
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

  return {
    kind,
    titles,
    form,
    feedback,
    busy,
    error,
    remaining,
    submit,
    resend,
    checkEmail,
    leave,
    route,
    currentUser,
  };
}
