<script setup lang="ts">
import { computed, reactive, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { ArrowUpRight, Sparkles, ShieldCheck } from 'lucide-vue-next';
import { authenticate, currentUser, refreshUser, clearSession } from './session';
import { csrf, send, message, fields } from '../../lib/http';
import { internalRedirect } from '../../app/router';
const route = useRoute(),
  router = useRouter();
const mode = computed(() => route.path.slice(1));
const titles: Record<string, string> = {
  entrar: 'Seu universo está aqui.',
  cadastro: 'Encontre a sua turma.',
  'recuperar-senha': 'Vamos recuperar seu acesso.',
  'reset-password': 'Um novo começo.',
  'verificar-email': 'Quase tudo pronto.',
  conexao: 'Uma pequena pausa na conexão.',
};
const descriptions: Record<string, string> = {
  entrar: 'Entre para continuar de onde sua última história parou.',
  cadastro: 'Guarde seus favoritos. Compartilhe suas opiniões. Conecte-se.',
  'recuperar-senha': 'Enviaremos as instruções para o e-mail da sua conta.',
  'reset-password': 'Escolha uma nova senha para voltar ao seu espaço.',
  'verificar-email': 'Confirme seu e-mail para compartilhar reviews e participar das conversas.',
  conexao: 'Não conseguimos acessar sua conta agora. Confira sua conexão e tente novamente.',
};
const form = reactive({
  name: '',
  email: String(route.query.email || ''),
  password: '',
  password_confirmation: '',
});
const busy = ref(false),
  error = ref<unknown>(),
  success = ref('');
const validation = computed(() => fields(error.value));
const hasForm = computed(() =>
  ['entrar', 'cadastro', 'recuperar-senha', 'reset-password'].includes(mode.value),
);
watch(mode, () => {
  error.value = undefined;
  success.value = '';
  form.password = '';
  form.password_confirmation = '';
});
async function submit() {
  busy.value = true;
  error.value = undefined;
  success.value = '';
  try {
    if (mode.value === 'entrar' || mode.value === 'cadastro') {
      await authenticate(mode.value === 'entrar' ? '/login' : '/register', { ...form });
      await router.replace(
        mode.value === 'cadastro' ? '/verificar-email' : internalRedirect(route.query.redirect),
      );
    } else {
      await csrf();
      await send(
        'post',
        mode.value === 'recuperar-senha' ? '/password/forgot' : '/password/reset',
        { ...form, token: route.query.token },
      );
      success.value =
        mode.value === 'recuperar-senha'
          ? 'Se este e-mail estiver cadastrado, você receberá as instruções em instantes.'
          : 'Senha atualizada. Entre novamente com sua nova senha.';
      if (mode.value === 'reset-password') clearSession();
    }
  } catch (caught) {
    error.value = caught;
  } finally {
    busy.value = false;
  }
}
async function verify(action: 'resend' | 'check') {
  busy.value = true;
  error.value = undefined;
  try {
    if (action === 'resend') {
      await send('post', '/email/verification-notification');
      success.value = 'Confira sua caixa de entrada e a pasta de spam.';
    } else {
      await refreshUser();
      if (currentUser.value?.email_verified_at) await router.replace('/inicio');
      else success.value = 'A confirmação ainda não chegou. Abra o link enviado para seu e-mail.';
    }
  } catch (caught) {
    error.value = caught;
  } finally {
    busy.value = false;
  }
}
</script>
<template>
  <div class="auth-shell">
    <aside class="auth-art">
      <RouterLink to="/entrar" class="brand"
        ><span class="brand-mark">f<span>✦</span></span
        >fave<span class="brand-light">space</span><span class="brand-dot">.</span></RouterLink
      >
      <div class="auth-orbits">
        <span class="orbit-one" /><span class="orbit-two" /><span class="orbital-star">✦</span
        ><span class="orbit-label">ANIMES · HISTÓRIAS · CONEXÕES</span>
      </div>
      <div class="auth-manifesto">
        <span class="eyebrow"><Sparkles :size="16" />CADA FAVORITO CONTA UMA HISTÓRIA</span>
        <h2>O que você ama<br />aproxima <em>você.</em></h2>
        <p>
          Um espaço para suas descobertas, suas opiniões<br />e as pessoas que compartilham delas.
        </p>
      </div>
      <span class="auth-art-footer">SEU UNIVERSO GANHOU UM NOVO ESPAÇO.</span>
    </aside>
    <main id="main" class="auth-content">
      <div class="auth-form">
        <RouterLink class="auth-mobile-brand brand" to="/entrar"
          >favespace<span class="accent">.</span></RouterLink
        ><span class="eyebrow">BEM-VINDO AO FAVESPACE</span>
        <h1>{{ titles[mode] }}</h1>
        <p class="subtitle">{{ descriptions[mode] }}</p>
        <p v-if="error" class="alert error" role="alert">{{ message(error) }}</p>
        <p v-if="success" class="alert success" role="status">{{ success }}</p>
        <form
          v-if="hasForm && !(success && mode === 'reset-password')"
          class="form-stack"
          @submit.prevent="submit"
        >
          <label v-if="mode === 'cadastro'"
            >Como podemos chamar você?<input
              v-model="form.name"
              autocomplete="name"
              required
              maxlength="255"
              placeholder="Seu nome"
              :aria-invalid="!!validation.name"
            /><span v-if="validation.name" class="field-error">{{
              validation.name[0]
            }}</span></label
          >
          <label
            >E-mail<input
              v-model="form.email"
              type="email"
              autocomplete="email"
              required
              maxlength="255"
              placeholder="voce@exemplo.com"
              :aria-invalid="!!validation.email"
            /><span v-if="validation.email" class="field-error">{{
              validation.email[0]
            }}</span></label
          >
          <label v-if="mode !== 'recuperar-senha'"
            >Senha<input
              v-model="form.password"
              type="password"
              :autocomplete="mode === 'entrar' ? 'current-password' : 'new-password'"
              required
              :minlength="mode === 'entrar' ? undefined : 8"
              placeholder="Sua senha"
              :aria-invalid="!!validation.password"
            /><span v-if="validation.password" class="field-error">{{
              validation.password[0]
            }}</span></label
          >
          <label v-if="mode === 'cadastro' || mode === 'reset-password'"
            >Confirme a senha<input
              v-model="form.password_confirmation"
              type="password"
              autocomplete="new-password"
              required
              minlength="8"
              placeholder="Repita sua senha"
          /></label>
          <RouterLink v-if="mode === 'entrar'" class="forgot-link" to="/recuperar-senha"
            >Esqueci minha senha</RouterLink
          ><span v-if="validation.token" class="field-error"
            >O link de recuperação expirou ou é inválido. Solicite um novo link.</span
          >
          <button class="button full" :disabled="busy">
            {{
              busy
                ? 'Aguarde…'
                : mode === 'entrar'
                  ? 'Entrar no meu espaço'
                  : mode === 'cadastro'
                    ? 'Criar meu espaço'
                    : mode === 'recuperar-senha'
                      ? 'Enviar instruções'
                      : 'Salvar nova senha'
            }}<ArrowUpRight :size="18" />
          </button>
        </form>
        <div v-if="mode === 'verificar-email'" class="form-stack">
          <span class="verification-icon"><ShieldCheck :size="38" /></span>
          <p v-if="route.query.verified === '1'" class="alert success">
            E-mail verificado. Seu espaço está pronto para novas conexões.
          </p>
          <template v-if="currentUser"
            ><button class="button" :disabled="busy" @click="verify('check')">
              Já confirmei meu e-mail</button
            ><button class="button secondary" :disabled="busy" @click="verify('resend')">
              Reenviar e-mail</button
            ><RouterLink class="text-link centered" to="/inicio"
              >Explorar enquanto isso →</RouterLink
            ></template
          ><RouterLink v-else class="button" to="/entrar">Entrar na minha conta</RouterLink>
        </div>
        <RouterLink
          v-if="mode === 'conexao'"
          class="button full"
          :to="internalRedirect(route.query.redirect)"
          >Tentar conectar novamente</RouterLink
        >
        <p class="auth-switch">
          <template v-if="mode === 'entrar'"
            >Ainda não tem uma conta?
            <RouterLink to="/cadastro">Crie seu espaço</RouterLink></template
          ><template v-else-if="mode === 'cadastro'"
            >Já faz parte? <RouterLink to="/entrar">Entre na sua conta</RouterLink></template
          ><RouterLink v-else-if="mode !== 'verificar-email'" to="/entrar"
            >Voltar para o login</RouterLink
          >
        </p>
        <p class="auth-footnote">Suas histórias favoritas. Seu jeito de compartilhar.</p>
      </div>
    </main>
  </div>
</template>
