import { useBlocksQuery } from './queries';
import * as api from './api';
import * as authApi from '../auth/api';
import { computed, reactive, ref, watch } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import type { ProfileVisibility } from '../../types/shared';
import { resetSocialCache } from '../../lib/query';
import { useAction } from '../../lib/action';
import { theme, setTheme, type Theme } from '../../lib/theme';
import { clearSession, restoreSession, logout } from '../auth/session';
import { notify } from '../../lib/feedback';
import { useOwnProfile } from './privacy';

export function useSettings() {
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
  const blocks = useBlocksQuery(currentPage, tab);
  async function saveProfile() {
    await run(async () => {
      const latest = await profile.refetch();
      if (latest.error) throw latest.error;
      previousPrivacy.value = latest.data?.visibility;
      if (!previousPrivacy.value)
        throw new Error('Não foi possível confirmar a privacidade atual.');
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
    const result = await api.updateProfile(body);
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
      await api.unblockUser(id);
      await resetSocialCache();
      notify('Conta desbloqueada. Os vínculos anteriores não foram restaurados.');
    });
  }
  async function changePassword() {
    await run(async () => {
      await authApi.changePassword({ ...password });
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
  function changeTheme(value: string | number | null | undefined) {
    setTheme(value as Theme);
  }

  return {
    blocks,
    tab,
    tabs,
    router,
    currentPage,
    profile,
    privacyConfirmation,
    form,
    password,
    busy,
    error,
    saveProfile,
    confirmPrivacy,
    unblock,
    changePassword,
    leaveAll,
    theme,
    changeTheme,
  };
}
