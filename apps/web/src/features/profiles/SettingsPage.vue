<script setup lang="ts">
import ProfileSettingsForm from './ProfileSettingsForm.vue';
import AppearanceSettings from './AppearanceSettings.vue';
import SecuritySettingsForm from './SecuritySettingsForm.vue';
import { computed } from 'vue';
import { useSettings } from './useSettings';
import { canWrite } from '../auth/session';
import AppButton from '../../components/ui/AppButton.vue';
import PageHeading from '../../components/ui/PageHeading.vue';
import AppTabs from '../../components/ui/AppTabs.vue';
import AsyncState from '../../components/ui/AsyncState.vue';
import FieldErrors from '../../components/ui/FieldErrors.vue';
import PaginationBar from '../../components/ui/PaginationBar.vue';
import ConfirmDialog from '../../components/ui/ConfirmDialog.vue';
import CloseFriendsPanel from './CloseFriendsPanel.vue';
import FollowRequestsPanel from './FollowRequestsPanel.vue';
const {
  blocks,
  tab,
  tabs,
  router,
  currentPage,
  profile,
  privacyConfirmation,
  form: profileForm,
  password: passwordForm,
  busy,
  error,
  saveProfile,
  confirmPrivacy,
  unblock,
  changePassword,
  leaveAll,
} = useSettings();
const form = computed({
  get: () => profileForm,
  set: (value) => Object.assign(profileForm, value),
});
const password = computed({
  get: () => passwordForm,
  set: (value) => Object.assign(passwordForm, value),
});
</script>
<template>
  <PageHeading><h1>Configurações</h1></PageHeading>
  <AppTabs label="Configurações">
    <button
      v-for="(text, key) in tabs"
      :id="`settings-${key}`"
      :key="key"
      role="tab"
      aria-controls="settings-content"
      :aria-selected="tab === key"
      :tabindex="tab === key ? 0 : -1"
      @click="router.replace({ query: { aba: key } })"
    >
      {{ text }}
    </button>
  </AppTabs>
  <div id="settings-content" role="tabpanel" :aria-labelledby="`settings-${tab}`">
    <FieldErrors :error="error" />
    <AsyncState
      v-if="tab === 'perfil'"
      :loading="profile.isPending.value"
      :error="profile.error.value"
      @retry="profile.refetch()"
    >
      <ProfileSettingsForm
        v-if="profile.data.value"
        v-model="form"
        :busy="busy"
        :error="error"
        @save="saveProfile"
      />
    </AsyncState>
    <AppearanceSettings v-else-if="tab === 'aparencia'" />
    <CloseFriendsPanel v-else-if="tab === 'amigos'" />
    <FollowRequestsPanel v-else-if="tab === 'solicitacoes'" />
    <section v-else-if="tab === 'bloqueios'">
      <p class="py-6 text-xs text-muted">
        Desbloquear uma conta não restaura follows ou associações.
      </p>
      <AsyncState
        :loading="blocks.isPending.value"
        :error="blocks.error.value"
        :empty="!blocks.data.value?.data.length"
        empty-title="Nenhuma conta bloqueada"
        @retry="blocks.refetch()"
      >
        <div
          v-for="item in blocks.data.value?.data"
          :key="item.id"
          class="flex items-start justify-between gap-3 border-b border-line py-5 hover:bg-subtle [&>div]:min-w-0"
        >
          <span>Conta #{{ item.blocked_id }}</span>
          <AppButton
            type="button"
            variant="ghost"
            size="sm"
            :disabled="busy || !canWrite()"
            @click="unblock(item.blocked_id)"
            >Desbloquear</AppButton
          >
        </div>
        <PaginationBar :meta="blocks.data.value?.meta" @change="currentPage = $event" />
      </AsyncState>
    </section>
    <SecuritySettingsForm
      v-else
      v-model="password"
      :busy="busy"
      :error="error"
      @change-password="changePassword"
      @logout-all="leaveAll"
    />
  </div>
  <ConfirmDialog
    v-if="privacyConfirmation"
    :title="form.visibility === 'private' ? 'Tornar perfil privado?' : 'Tornar perfil público?'"
    :busy="busy"
    @close="privacyConfirmation = false"
  >
    <p v-if="form.visibility === 'private'">
      Seus seguidores atuais serão mantidos. Listas, reviews de todas as versões e históricos
      públicos passarão à audiência Seguidores.
    </p>
    <p v-else>
      Seus pedidos de follow pendentes serão aceitos. Listas, reviews de todas as versões e
      históricos da audiência Seguidores passarão a Público.
    </p>
    <p class="text-xs text-muted">
      As audiências Amigos, Amigos próximos e Somente eu serão preservadas.
    </p>
    <FieldErrors :error="error" />
    <div class="flex flex-wrap items-center gap-3">
      <AppButton type="button" :disabled="busy" @click="privacyConfirmation = false"
        >Cancelar</AppButton
      >
      <AppButton type="button" variant="primary" :loading="busy" @click="confirmPrivacy"
        >Confirmar alteração</AppButton
      >
    </div>
  </ConfirmDialog>
</template>
