<script setup lang="ts">
import BrandMark from '../../components/ui/BrandMark.vue';
import FormField from '../../components/ui/FormField.vue';
import StatusMessage from '../../components/ui/StatusMessage.vue';
import ButtonLink from '../../components/ui/ButtonLink.vue';
import AppButton from '../../components/ui/AppButton.vue';
import AppInput from '../../components/ui/AppInput.vue';
import FieldErrors from '../../components/ui/FieldErrors.vue';
import { useAuthForm } from './useAuthForm';
const {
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
} = useAuthForm();
</script>
<template>
  <main
    id="main"
    class="mx-auto max-w-md px-6 py-12 [&>form]:mt-6 [&>h1]:mb-3 [&>h1]:text-3xl [&>h1]:font-bold [&>p]:mb-6 [&>p]:text-sm [&>p]:text-muted"
    tabindex="-1"
  >
    <BrandMark class="mb-10 inline-block" />
    <h1>{{ titles[kind] }}</h1>
    <p v-if="kind === 'entrar'">Entre para acompanhar sua lista e as pessoas que você segue.</p>
    <p v-else-if="kind === 'cadastro'">
      Crie sua conta para acompanhar animes e compartilhar reviews.
    </p>
    <FieldErrors :error="error" />
    <StatusMessage v-if="feedback">{{ feedback }}</StatusMessage>
    <template v-if="kind === 'verificar-email'"
      ><p class="wrap-anywhere whitespace-pre-wrap">
        Abra o link de verificação enviado ao seu e-mail. Depois, volte e confira a verificação.
      </p>
      <div v-if="currentUser" class="mt-5 flex flex-col gap-5">
        <AppButton :disabled="busy" @click="checkEmail" variant="primary">
          Já verifiquei meu e-mail</AppButton
        ><AppButton :disabled="busy" @click="resend">Reenviar link</AppButton
        ><ButtonLink class="justify-start border-0 p-0" to="/explorar" variant="ghost"
          >Explorar enquanto isso</ButtonLink
        ><AppButton :disabled="busy" @click="leave" variant="ghost">Sair da conta</AppButton>
      </div>
      <ButtonLink v-else class="justify-start border-0 p-0" to="/entrar" variant="ghost"
        >Entre para reenviar o link</ButtonLink
      ></template
    >
    <form v-else class="flex flex-col gap-5" @submit.prevent="submit">
      <FormField
        v-if="kind === 'cadastro'"
        v-slot="{ control }"
        label="Nome"
        name="name"
        :error="error"
      >
        <AppInput
          v-bind="control"
          v-model="form.name"
          autocomplete="name"
          required
          maxlength="255"
        /> </FormField
      ><FormField
        v-if="kind !== 'conexao'"
        v-slot="{ control }"
        label="E-mail"
        name="email"
        :error="error"
      >
        <AppInput
          v-bind="control"
          v-model="form.email"
          type="email"
          autocomplete="email"
          required
          maxlength="255"
        /> </FormField
      ><FormField
        v-if="['entrar', 'cadastro', 'reset-password'].includes(kind)"
        v-slot="{ control }"
        label="Senha"
        name="password"
        :error="error"
      >
        <AppInput
          v-bind="control"
          v-model="form.password"
          type="password"
          :autocomplete="kind === 'entrar' ? 'current-password' : 'new-password'"
          required
          :minlength="kind === 'entrar' ? undefined : 8"
        /> </FormField
      ><FormField
        v-if="['cadastro', 'reset-password'].includes(kind)"
        v-slot="{ control }"
        label="Confirme a senha"
        name="password_confirmation"
        :error="error"
      >
        <AppInput
          v-bind="control"
          v-model="form.password_confirmation"
          type="password"
          autocomplete="new-password"
          required
          minlength="8"
        /> </FormField
      ><AppButton
        :disabled="busy || (kind === 'reset-password' && !route.query.token)"
        variant="primary"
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
      </AppButton>
      <p v-if="kind === 'reset-password' && !route.query.token" class="text-sm text-danger">
        O link está incompleto. Solicite uma nova recuperação de senha.
      </p>
    </form>
    <p v-if="remaining" class="text-xs text-muted" role="status">
      Tente novamente em {{ remaining }} segundos.
    </p>
    <div class="mt-6 flex flex-wrap justify-between gap-3 text-sm text-accent">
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
