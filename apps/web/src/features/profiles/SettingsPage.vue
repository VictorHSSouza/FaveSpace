<script setup lang="ts">
import { reactive, ref, watch } from 'vue';
import { useRouter } from 'vue-router';
import { useQuery } from '@tanstack/vue-query';
import { currentUser, refreshUser, clearSession, logout } from '../auth/session';
import { resource, page, send, message, fields } from '../../lib/http';
import { queryClient } from '../../lib/query';
import { notify } from '../../lib/feedback';
import type { User } from '../../types/api';
import AsyncState from '../../components/ui/AsyncState.vue';
import PaginationBar from '../../components/ui/PaginationBar.vue';
const router = useRouter(),
  busy = ref(false),
  error = ref<unknown>(),
  blockPage = ref(1);
const form = reactive({
  name: currentUser.value?.name || '',
  username: currentUser.value?.username || '',
  bio: currentUser.value?.bio || '',
  avatar: currentUser.value?.avatar || '',
});
const password = reactive({ current_password: '', password: '', password_confirmation: '' });
const profile = useQuery({
  queryKey: ['profile', 'me'],
  queryFn: () => resource<User>('/profile/me'),
});
watch(
  profile.data,
  (user) => {
    if (user)
      Object.assign(form, {
        name: user.name,
        username: user.username || '',
        bio: user.bio || '',
        avatar: user.avatar || '',
      });
  },
  { immediate: true },
);
const blocks = useQuery({
  queryKey: ['blocks', blockPage],
  queryFn: ({ signal }) =>
    page<{ id: number; blocked_id: number; blocked_user?: User }>(
      '/blocks',
      { page: blockPage.value },
      signal,
    ),
});
async function saveProfile() {
  busy.value = true;
  error.value = undefined;
  try {
    await send('put', '/profile/me', {
      ...form,
      username: form.username || null,
      bio: form.bio || null,
      avatar: form.avatar || null,
    });
    await refreshUser();
    await queryClient.invalidateQueries({ queryKey: ['profile'] });
    notify('Seu perfil ganhou uma atualização.');
  } catch (caught) {
    error.value = caught;
  } finally {
    busy.value = false;
  }
}
async function savePassword() {
  busy.value = true;
  error.value = undefined;
  try {
    await send('put', '/password', password);
    clearSession();
    await router.replace('/entrar');
    notify('Senha atualizada. Entre novamente em sua conta.');
  } catch (caught) {
    error.value = caught;
  } finally {
    busy.value = false;
  }
}
async function revoke() {
  busy.value = true;
  try {
    await logout(true);
    await router.replace('/entrar');
    notify('Todas as sessões foram encerradas.');
  } catch (caught) {
    notify(message(caught), true);
  } finally {
    busy.value = false;
  }
}
async function unblock(id: number) {
  busy.value = true;
  try {
    await send('delete', `/users/${id}/block`);
    await blocks.refetch();
    notify('Conta desbloqueada.');
  } catch (caught) {
    notify(message(caught), true);
  } finally {
    busy.value = false;
  }
}
</script>
<template>
  <div class="page-heading">
    <div>
      <span class="eyebrow">DO SEU JEITO</span>
      <h1>Seu perfil. <em>Seu espaço.</em></h1>
      <p class="subtitle">Ajuste os detalhes que fazem este universo ser seu.</p>
    </div>
  </div>
  <p v-if="error" class="alert error" role="alert">
    {{ message(error)
    }}<span v-for="(errors, key) in fields(error)" :key="key" class="field-error">{{
      errors[0]
    }}</span>
  </p>
  <div class="settings-grid">
    <section class="panel padded">
      <h2>Sobre você</h2>
      <AsyncState
        :loading="profile.isPending.value"
        :error="profile.error.value"
        @retry="profile.refetch()"
        ><form class="form-stack" @submit.prevent="saveProfile">
          <label
            >Nome<input v-model="form.name" required maxlength="255" autocomplete="name" /></label
          ><label
            >Nome de usuário<input
              v-model="form.username"
              maxlength="50"
              autocomplete="username" /></label
          ><label
            >Bio<textarea
              v-model="form.bio"
              maxlength="500"
              rows="3"
              placeholder="O que faz parte do seu universo?"
            /></label
          ><label
            >Endereço da sua imagem<input
              v-model="form.avatar"
              type="url"
              placeholder="https://…"
            /><small>Use o endereço público de uma imagem.</small></label
          ><button class="button" :disabled="busy">Salvar perfil</button>
        </form></AsyncState
      >
    </section>
    <section class="panel padded">
      <h2>Segurança</h2>
      <form class="form-stack" @submit.prevent="savePassword">
        <label
          >Senha atual<input
            v-model="password.current_password"
            type="password"
            autocomplete="current-password"
            required /></label
        ><label
          >Nova senha<input
            v-model="password.password"
            type="password"
            autocomplete="new-password"
            required
            minlength="8" /></label
        ><label
          >Confirme a nova senha<input
            v-model="password.password_confirmation"
            type="password"
            autocomplete="new-password"
            required
            minlength="8"
        /></label>
        <p class="muted small">Atualizar a senha encerra todas as sessões da sua conta.</p>
        <button class="button" :disabled="busy">Atualizar senha</button>
      </form>
      <hr />
      <button class="text-link danger" :disabled="busy" @click="revoke">
        Sair de todos os dispositivos
      </button>
    </section>
  </div>
  <section class="reading-section">
    <h2>Contas bloqueadas</h2>
    <AsyncState
      :loading="blocks.isPending.value"
      :error="blocks.error.value"
      :empty="!blocks.data.value?.data.length"
      title="Nenhuma conta bloqueada"
      @retry="blocks.refetch()"
      ><div v-for="block in blocks.data.value?.data" :key="block.id" class="panel profile-list">
        <strong>{{ block.blocked_user?.name || `Conta #${block.blocked_id}` }}</strong
        ><button class="button secondary" :disabled="busy" @click="unblock(block.blocked_id)">
          Desbloquear
        </button>
      </div>
      <PaginationBar
        v-if="blocks.data.value"
        :current="blockPage"
        :last="blocks.data.value.meta.last_page"
        @change="blockPage = $event"
    /></AsyncState>
  </section>
</template>
