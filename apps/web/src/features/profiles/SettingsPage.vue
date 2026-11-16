<script setup lang="ts">
import { computed, reactive, ref, watch } from 'vue';
import { useQuery } from '@tanstack/vue-query';
import { useRoute, useRouter } from 'vue-router';
import type { Profile, ProfileVisibility } from '../../types/api';
import { page, send } from '../../lib/http';
import { resetSocialCache } from '../../lib/query';
import { useAction } from '../../lib/action';
import { theme, setTheme, type Theme } from '../../lib/theme';
import { clearSession, restoreSession, logout, canWrite } from '../auth/session';
import { notify } from '../../lib/feedback';
import AsyncState from '../../components/ui/AsyncState.vue';
import FieldErrors from '../../components/ui/FieldErrors.vue';
import PaginationBar from '../../components/ui/PaginationBar.vue';
import ConfirmDialog from '../../components/ui/ConfirmDialog.vue';
import CloseFriendsPanel from './CloseFriendsPanel.vue';
import FollowRequestsPanel from './FollowRequestsPanel.vue';
import { useOwnProfile, profileLabels } from './privacy';
const route = useRoute(),
  router = useRouter();
const tabs = {
  perfil: 'Perfil',
  aparencia: 'Aparência',
  amigos: 'Amigos próximos',
  solicitacoes: 'Solicitações',
  bloqueios: 'Bloqueios',
  seguranca: 'Segurança',
};
type Tab = keyof typeof tabs;
const tab = computed(() =>
  route.query.aba && Object.hasOwn(tabs, String(route.query.aba))
    ? (String(route.query.aba) as Tab)
    : 'perfil',
);
const currentPage = ref(1);
const profile = useOwnProfile();
const privacyConfirmation = ref(false);
const previousPrivacy = ref<ProfileVisibility>();
const form = reactive({
  name: '',
  username: '',
  bio: '',
  avatar: '',
  visibility: 'public' as ProfileVisibility,
});
let initial: typeof form | undefined;
watch(
  profile.data,
  (value) => {
    if (value && !initial) {
      Object.assign(form, {
        name: value.name,
        username: value.username ?? '',
        bio: value.bio ?? '',
        avatar: value.avatar ?? '',
        visibility: value.visibility ?? 'public',
      });
      initial = { ...form };
    }
  },
  { immediate: true },
);
const password = reactive({ current_password: '', password: '', password_confirmation: '' });
const { busy, error, run } = useAction();
const blocks = useQuery({
  queryKey: ['relationships', 'blocks', currentPage],
  queryFn: ({ signal }) =>
    page<{ id: number; blocked_id: number }>('/blocks', { page: currentPage.value }, signal),
  enabled: computed(() => tab.value === 'bloqueios'),
});
async function saveProfile() {
  await run(async () => {
    const latest = await profile.refetch();
    if (latest.error) throw latest.error;
    previousPrivacy.value = latest.data?.visibility;
    if (!previousPrivacy.value) throw new Error('Não foi possível confirmar a privacidade atual.');
    if (form.visibility !== previousPrivacy.value) privacyConfirmation.value = true;
    else await persistProfile();
  });
}
async function confirmPrivacy() {
  await run(async () => {
    const latest = await profile.refetch();
    if (latest.error) throw latest.error;
    if (latest.data?.visibility !== previousPrivacy.value) {
      privacyConfirmation.value = false;
      throw new Error('A privacidade mudou em outra sessão. Revise os dados e salve novamente.');
    }
    await persistProfile();
  });
}
async function persistProfile() {
  const body: Record<string, unknown> = {};
  for (const key of Object.keys(form) as (keyof typeof form)[])
    if (form[key] !== (key === 'visibility' ? previousPrivacy.value : initial?.[key]))
      body[key] = ['bio', 'username', 'avatar'].includes(key) && !form[key] ? null : form[key];
  const result = await send<{ data: Profile }>('put', '/profile/me', body);
  Object.assign(form, {
    name: result.data.name,
    username: result.data.username ?? '',
    bio: result.data.bio ?? '',
    avatar: result.data.avatar ?? '',
    visibility: result.data.visibility,
  });
  initial = { ...form };
  privacyConfirmation.value = false;
  await restoreSession(true);
  await resetSocialCache();
  notify('Perfil atualizado.');
}
async function unblock(id: number) {
  await run(async () => {
    await send('delete', `/users/${id}/block`);
    await resetSocialCache();
    notify('Conta desbloqueada. Os vínculos anteriores não foram restaurados.');
  });
}
async function changePassword() {
  await run(async () => {
    await send('put', '/password', { ...password });
    password.current_password = '';
    password.password = '';
    password.password_confirmation = '';
    clearSession();
    await router.replace('/entrar');
    notify('Senha alterada. Entre novamente.');
  });
}
async function leaveAll() {
  await run(async () => {
    await logout(true);
    await router.replace('/entrar');
  });
}
</script>
<template>
  <header class="page-heading"><h1>Configurações</h1></header>
  <div class="tabs" role="tablist" aria-label="Configurações">
    <button
      v-for="(text, key) in tabs"
      :id="`settings-${key}`"
      :key="key"
      role="tab"
      aria-controls="settings-content"
      :aria-selected="tab === key"
      @click="router.replace({ query: { aba: key } })"
    >
      {{ text }}
    </button>
  </div>
  <div id="settings-content" role="tabpanel" :aria-labelledby="`settings-${tab}`">
    <FieldErrors :error="error" /><AsyncState
      v-if="tab === 'perfil'"
      :loading="profile.isPending.value"
      :error="profile.error.value"
      @retry="profile.refetch()"
      ><form v-if="profile.data.value" class="content-pad stack" @submit.prevent="saveProfile">
        <label
          >Nome<input
            v-model="form.name"
            required
            maxlength="255"
            autocomplete="name" /><FieldErrors :error="error" field="name" /></label
        ><label
          >Nome de usuário<input
            v-model="form.username"
            maxlength="50"
            autocomplete="username" /><FieldErrors :error="error" field="username" /></label
        ><label
          >Bio<textarea v-model="form.bio" rows="4" maxlength="500" /><FieldErrors
            :error="error"
            field="bio" /></label
        ><label
          >URL do avatar<input
            v-model="form.avatar"
            type="url"
            maxlength="255"
            placeholder="https://" /><FieldErrors :error="error" field="avatar" /></label
        ><label
          >Privacidade do perfil<select
            v-model="form.visibility"
            aria-label="Privacidade do perfil"
          >
            <option v-for="(label, value) in profileLabels" :key="value" :value="value">
              {{ label }}
            </option></select
          ><FieldErrors :error="error" field="visibility"
        /></label>
        <p class="muted small">
          Perfis privados exigem aprovação para seguir. Alterar a privacidade também converte as
          audiências Público e Seguidores do seu conteúdo.
        </p>
        <button class="button primary" :disabled="busy || !canWrite()">Salvar perfil</button>
      </form></AsyncState
    >
    <section v-else-if="tab === 'aparencia'" class="content-pad stack">
      <label
        >Tema<select
          aria-label="Tema"
          :value="theme"
          @change="setTheme(($event.target as HTMLSelectElement).value as Theme)"
        >
          <option value="auto">Automático, conforme o sistema</option>
          <option value="light">Claro</option>
          <option value="dark">Escuro</option>
        </select></label
      >
    </section>
    <CloseFriendsPanel v-else-if="tab === 'amigos'" /><FollowRequestsPanel
      v-else-if="tab === 'solicitacoes'"
    /><template v-else-if="tab === 'bloqueios'"
      ><p class="content-pad muted small">
        Desbloquear uma conta não restaura follows ou associações.
      </p>
      <AsyncState
        :loading="blocks.isPending.value"
        :error="blocks.error.value"
        :empty="!blocks.data.value?.data.length"
        empty-title="Nenhuma conta bloqueada"
        @retry="blocks.refetch()"
        ><div v-for="item in blocks.data.value?.data" :key="item.id" class="row row-top">
          <span>Conta #{{ item.blocked_id }}</span
          ><button
            class="text-button small"
            :disabled="busy || !canWrite()"
            @click="unblock(item.blocked_id)"
          >
            Desbloquear
          </button>
        </div>
        <PaginationBar :meta="blocks.data.value?.meta" @change="currentPage = $event" /></AsyncState
    ></template>
    <section v-else class="content-pad stack">
      <h2>Alterar senha</h2>
      <p class="muted small">Trocar a senha encerra todos os acessos, incluindo esta sessão.</p>
      <form class="stack" @submit.prevent="changePassword">
        <label
          >Senha atual<input
            v-model="password.current_password"
            type="password"
            required
            autocomplete="current-password" /></label
        ><label
          >Nova senha<input
            v-model="password.password"
            type="password"
            required
            minlength="8"
            autocomplete="new-password" /></label
        ><label
          >Confirme a nova senha<input
            v-model="password.password_confirmation"
            type="password"
            required
            minlength="8"
            autocomplete="new-password" /></label
        ><button class="button primary" :disabled="busy">Alterar senha</button>
      </form>
      <h2>Todos os dispositivos</h2>
      <button class="danger" :disabled="busy" @click="leaveAll">Encerrar todas as sessões</button>
    </section>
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
    <p class="muted small">As audiências Amigos, Amigos próximos e Somente eu serão preservadas.</p>
    <FieldErrors :error="error" />
    <div class="actions">
      <button :disabled="busy" @click="privacyConfirmation = false">Cancelar</button
      ><button class="button primary" :disabled="busy" @click="confirmPrivacy">
        Confirmar alteração
      </button>
    </div>
  </ConfirmDialog>
</template>
