<script setup lang="ts">
import { onBeforeUnmount, onMounted, ref } from 'vue';
import { useRouter } from 'vue-router';
import { authApi } from '@/api';
import { useAction } from '@/composables/useAsync';
import { useConfirm } from '@/composables/useConfirm';
import { useSession } from '@/composables/useSession';
import { useToast } from '@/composables/useToast';
import { formatDate } from '@/lib/format';
import { errorMessage } from '@/lib/http';
import AuthLayout from '@/components/layout/AuthLayout.vue';
import BaseButton from '@/components/ui/BaseButton.vue';
import EmailChangeDialog from '@/components/settings/EmailChangeDialog.vue';
import DeleteAccountDialog from '@/components/settings/DeleteAccountDialog.vue';

// Sem e-mail confirmado, o site todo é esta tela: reenviar, trocar o endereço, sair ou excluir.
const router = useRouter();
const toast = useToast();
const session = useSession();
const { confirm } = useConfirm();
const { user } = session;

const sent = ref(false);
const resend = useAction(authApi.resendVerification);
async function send() {
  if ((await resend.run()) !== undefined) sent.value = true;
  else toast.error(resend.error.value);
}

// O link abre em outra aba: ao voltar para esta, a sessão é conferida de novo.
const checking = ref(false);
async function check(quiet = false) {
  checking.value = true;
  try {
    await session.restore(true);
    if (!quiet && !user.value?.email_verified_at)
      toast.info('Ainda não recebemos a confirmação. Abra o link do e-mail.');
  } catch (error) {
    if (!quiet) toast.error(errorMessage(error));
  } finally {
    checking.value = false;
  }
}
function onVisible() {
  if (document.visibilityState === 'visible') void check(true);
}
onMounted(() => document.addEventListener('visibilitychange', onVisible));
onBeforeUnmount(() => document.removeEventListener('visibilitychange', onVisible));

const changing = ref(false);
function onChanged(pending: string) {
  changing.value = false;
  toast.success(`Link enviado para ${pending}.`);
}
const cancel = useAction(authApi.cancelEmailChange);
async function cancelChange() {
  if ((await cancel.run()) === undefined) return void toast.error(cancel.error.value);
  if (user.value) user.value = { ...user.value, pending_email: null };
}

const leaving = ref(false);
async function signOut() {
  const ok = await confirm({
    title: 'Sair da sua conta?',
    message: 'Para voltar neste aparelho, será preciso entrar de novo.',
    action: 'Sair',
  });
  if (!ok) return;
  leaving.value = true;
  try {
    await session.logout();
    await router.push({ name: 'auth' });
  } finally {
    leaving.value = false;
  }
}

const deleting = ref(false);
async function onDeleted(deletesAt: string) {
  deleting.value = false;
  await router.push({ name: 'auth' });
  toast.success(
    `Sua conta será apagada em ${formatDate(deletesAt)}. Para cancelar, é só entrar de novo antes disso.`,
  );
}
</script>

<template>
  <AuthLayout
    title="Confirme seu e-mail"
    subtitle="Falta um passo para começar a usar o FaveSpace."
  >
    <div class="flex flex-col gap-6">
      <div class="flex flex-col gap-2 text-sm">
        <p>
          Enviamos um link para
          <strong class="break-all text-ink-strong">{{ user?.email }}</strong>. Abra o link para
          confirmar o endereço.
        </p>
        <p class="text-muted">Não chegou? Olhe a caixa de spam ou de promoções.</p>
      </div>

      <div
        v-if="user?.pending_email"
        class="flex flex-col gap-2 rounded-lg border border-line p-3 text-sm"
        role="status"
      >
        <p>
          Trocando para
          <strong class="break-all text-ink-strong">{{ user.pending_email }}</strong>: o link foi
          para esse endereço.
        </p>
        <button
          type="button"
          class="tap self-start font-semibold text-accent underline-offset-4 hover:underline disabled:opacity-60"
          :disabled="cancel.pending.value"
          @click="cancelChange"
        >
          Cancelar a troca
        </button>
      </div>

      <div class="flex flex-col gap-2">
        <BaseButton class="w-full" :loading="checking" @click="check()">Já confirmei</BaseButton>
        <BaseButton
          class="w-full"
          variant="outline"
          :loading="resend.pending.value"
          :disabled="sent"
          @click="send"
        >
          {{ sent ? 'E-mail reenviado' : 'Reenviar e-mail' }}
        </BaseButton>
      </div>

      <div class="flex flex-wrap justify-center gap-x-6 gap-y-2 text-sm font-medium">
        <button type="button" class="tap text-accent hover:underline" @click="changing = true">
          Trocar e-mail
        </button>
        <button
          type="button"
          class="tap text-muted hover:text-ink hover:underline disabled:opacity-60"
          :disabled="leaving"
          @click="signOut"
        >
          Sair
        </button>
        <button
          type="button"
          class="tap text-muted hover:text-red-600 hover:underline dark:hover:text-red-400"
          @click="deleting = true"
        >
          Excluir conta
        </button>
      </div>
    </div>
    <EmailChangeDialog :open="changing" @close="changing = false" @saved="onChanged" />
    <DeleteAccountDialog :open="deleting" @close="deleting = false" @deleted="onDeleted" />
  </AuthLayout>
</template>
