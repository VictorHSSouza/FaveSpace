<script setup lang="ts">
import { ref } from 'vue';
import { useRouter } from 'vue-router';
import { authApi, profileApi, usernameApi } from '@/api';
import type { Profile, UsernameState } from '@/api/types';
import { useAction, useAsync } from '@/composables/useAsync';
import { useConfirm } from '@/composables/useConfirm';
import { useSession } from '@/composables/useSession';
import { useToast } from '@/composables/useToast';
import { formatDate } from '@/lib/format';
import { errorMessage } from '@/lib/http';
import PasswordDialog from '@/components/settings/PasswordDialog.vue';
import DeleteAccountDialog from '@/components/settings/DeleteAccountDialog.vue';
import EmailChangeDialog from '@/components/settings/EmailChangeDialog.vue';
import AccountExportRow from '@/components/settings/AccountExportRow.vue';
import SettingRow from '@/components/settings/SettingRow.vue';
import UsernameDialog from '@/components/social/UsernameDialog.vue';
import ProfileEditor from '@/components/social/ProfileEditor.vue';
import AvatarDialog from '@/components/social/AvatarDialog.vue';
import UserAvatar from '@/components/ui/UserAvatar.vue';
import AsyncState from '@/components/ui/AsyncState.vue';
import BaseButton from '@/components/ui/BaseButton.vue';

const router = useRouter();
const toast = useToast();
const { confirm } = useConfirm();
const session = useSession();
const { user, isVerified } = session;

const profile = useAsync((signal) => profileApi.show(undefined, signal));
const editing = ref(false);
function onSaved(updated: Profile) {
  profile.data.value = updated;
  if (user.value) user.value = { ...user.value, name: updated.name };
  editing.value = false;
  toast.success('Perfil atualizado.');
}
const choosingPhoto = ref(false);
function onAvatar(avatar: string | null) {
  if (profile.data.value) profile.data.value = { ...profile.data.value, avatar };
  toast.success(avatar ? 'Foto atualizada.' : 'Foto removida.');
}

const username = useAsync((signal) => usernameApi.show(signal));
const changingUsername = ref(false);
function onUsernameSaved(state: UsernameState) {
  username.data.value = state;
  if (profile.data.value) profile.data.value = { ...profile.data.value, username: state.username };
  changingUsername.value = false;
  toast.success(`Agora você é @${state.username}.`);
}

// Trocar o e-mail: o novo só vale depois do link; até lá, a linha mostra o endereço esperando.
const changingEmail = ref(false);
function onEmailChange(pending: string) {
  changingEmail.value = false;
  toast.success(`Link enviado para ${pending}. Abra o link para concluir a troca.`);
}
const cancelEmail = useAction(authApi.cancelEmailChange);
async function cancelEmailChange() {
  if ((await cancelEmail.run()) === undefined) return void toast.error(cancelEmail.error.value);
  if (user.value) user.value = { ...user.value, pending_email: null };
  toast.info('Troca de e-mail cancelada.');
}

const changingPassword = ref(false);
async function onPasswordChanged() {
  changingPassword.value = false;
  await router.push({ name: 'auth' });
  toast.success('Senha trocada. Entre com a senha nova.');
}

const deleting = ref(false);
async function onDeleted(deletesAt: string) {
  deleting.value = false;
  await router.push({ name: 'auth' });
  toast.success(
    `Sua conta será apagada em ${formatDate(deletesAt)}. Para cancelar, é só entrar de novo antes disso.`,
  );
}

const leaving = ref(false);
async function signOutEverywhere() {
  const ok = await confirm({
    title: 'Sair de todos os aparelhos?',
    message: 'Sua conta sai deste e de todos os outros, e eles deixam de receber notificações.',
    action: 'Sair de todos',
    danger: true,
  });
  if (!ok) return;
  leaving.value = true;
  try {
    await session.logoutAll();
    await router.push({ name: 'auth' });
    toast.success('Sua conta saiu de todos os aparelhos.');
  } catch (error) {
    toast.error(errorMessage(error));
  } finally {
    leaving.value = false;
  }
}
</script>

<template>
  <div class="py-4">
    <AsyncState
      :loading="profile.loading.value && !profile.data.value"
      :error="profile.error.value"
      @retry="profile.reload"
    >
      <template v-if="profile.data.value && user">
        <SettingRow
          title="Foto de perfil"
          hint="Aparece no seu perfil e ao lado do que você publica."
        >
          <div class="flex items-center gap-3">
            <UserAvatar
              :name="profile.data.value.name"
              :src="profile.data.value.avatar"
              size="sm"
            />
            <BaseButton
              size="sm"
              variant="outline"
              :disabled="!isVerified"
              @click="choosingPhoto = true"
            >
              {{ profile.data.value.avatar ? 'Trocar foto' : 'Adicionar foto' }}
            </BaseButton>
          </div>
        </SettingRow>
        <SettingRow title="Perfil" hint="Nome e bio.">
          <BaseButton size="sm" variant="outline" :disabled="!isVerified" @click="editing = true">
            Editar perfil
          </BaseButton>
        </SettingRow>
        <SettingRow title="Nome de usuário">
          <template #hint>
            {{ profile.data.value.username ? `@${profile.data.value.username}` : 'Não escolhido.' }}
            <template v-if="username.data.value?.next_change_at">
              · outro nome a partir de {{ formatDate(username.data.value.next_change_at) }}
            </template>
          </template>
          <BaseButton
            size="sm"
            variant="outline"
            :disabled="!isVerified || !username.data.value"
            @click="changingUsername = true"
          >
            Trocar nome
          </BaseButton>
        </SettingRow>
        <SettingRow title="E-mail">
          <template #hint>
            {{ user.email }}
            <template v-if="user.pending_email">
              · trocando para {{ user.pending_email }}: abra o link enviado a ele
            </template>
          </template>
          <div class="flex flex-wrap items-center justify-end gap-3">
            <button
              v-if="user.pending_email"
              type="button"
              class="tap text-sm font-medium text-muted hover:text-ink hover:underline disabled:opacity-60"
              :disabled="cancelEmail.pending.value"
              @click="cancelEmailChange"
            >
              Cancelar troca
            </button>
            <BaseButton size="sm" variant="outline" @click="changingEmail = true">
              Trocar e-mail
            </BaseButton>
          </div>
        </SettingRow>
        <SettingRow title="Senha" hint="Trocar a senha sai da conta em todos os aparelhos.">
          <BaseButton size="sm" variant="outline" @click="changingPassword = true">
            Trocar senha
          </BaseButton>
        </SettingRow>
        <SettingRow
          title="Aparelhos conectados"
          hint="Use se você entrou em um computador que não é seu ou perdeu o celular."
        >
          <BaseButton size="sm" variant="outline" :loading="leaving" @click="signOutEverywhere">
            Sair de todos
          </BaseButton>
        </SettingRow>
        <AccountExportRow />
        <SettingRow
          title="Termos e privacidade"
          hint="O que vale no FaveSpace e o que fazemos com seus dados."
        >
          <div class="flex flex-wrap gap-x-5 gap-y-1 text-sm font-medium">
            <RouterLink :to="{ name: 'legal-terms' }" class="tap text-accent hover:underline">
              Termos de uso
            </RouterLink>
            <RouterLink :to="{ name: 'legal-privacy' }" class="tap text-accent hover:underline">
              Privacidade
            </RouterLink>
          </div>
        </SettingRow>
        <SettingRow
          title="Excluir conta"
          hint="Some na hora para os outros e é apagada de vez em 30 dias. Entrar antes disso cancela."
        >
          <BaseButton size="sm" variant="danger" @click="deleting = true">Excluir conta</BaseButton>
        </SettingRow>

        <EmailChangeDialog
          :open="changingEmail"
          @close="changingEmail = false"
          @saved="onEmailChange"
        />
        <UsernameDialog
          :open="changingUsername"
          @close="changingUsername = false"
          @saved="onUsernameSaved"
        />
        <ProfileEditor
          :open="editing"
          :profile="profile.data.value"
          @close="editing = false"
          @saved="onSaved"
          @avatar="onAvatar"
        />
        <AvatarDialog
          :open="choosingPhoto"
          :name="profile.data.value.name"
          :current="profile.data.value.avatar"
          @close="choosingPhoto = false"
          @changed="onAvatar"
        />
      </template>
    </AsyncState>

    <!-- Fora do bloco acima: trocar a senha ou excluir a conta encerra a sessão, e a janela ainda precisa avisar. -->
    <PasswordDialog
      :open="changingPassword"
      @close="changingPassword = false"
      @changed="onPasswordChanged"
    />
    <DeleteAccountDialog :open="deleting" @close="deleting = false" @deleted="onDeleted" />
  </div>
</template>
