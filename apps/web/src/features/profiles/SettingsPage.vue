<script setup lang="ts">
import { useSettings } from './useSettings';
import { canWrite } from '../auth/session';
import { profileLabels } from './privacy';
import AppButton from '../../components/ui/AppButton.vue';
import AppInput from '../../components/ui/AppInput.vue';
import AppSelect from '../../components/ui/AppSelect.vue';
import AppTextarea from '../../components/ui/AppTextarea.vue';
import FormField from '../../components/ui/FormField.vue';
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
} = useSettings();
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
      <form v-if="profile.data.value" class="content-pad stack" @submit.prevent="saveProfile">
        <FormField v-slot="{ control }" label="Nome" name="name" :error="error">
          <AppInput
            v-bind="control"
            v-model="form.name"
            required
            maxlength="255"
            autocomplete="name"
          />
        </FormField>
        <FormField v-slot="{ control }" label="Nome de usuário" name="username" :error="error">
          <AppInput
            v-bind="control"
            v-model="form.username"
            maxlength="50"
            autocomplete="username"
          />
        </FormField>
        <FormField v-slot="{ control }" label="Bio" name="bio" :error="error">
          <AppTextarea v-bind="control" v-model="form.bio" rows="4" maxlength="500" />
        </FormField>
        <FormField v-slot="{ control }" label="URL do avatar" name="avatar" :error="error">
          <AppInput
            v-bind="control"
            v-model="form.avatar"
            type="url"
            maxlength="255"
            placeholder="Endereço da imagem"
          />
        </FormField>
        <FormField
          v-slot="{ control }"
          label="Privacidade do perfil"
          name="visibility"
          :error="error"
        >
          <AppSelect v-bind="control" v-model="form.visibility">
            <option v-for="(label, audience) in profileLabels" :key="audience" :value="audience">
              {{ label }}
            </option>
          </AppSelect>
        </FormField>
        <p class="muted small">
          Perfis privados exigem aprovação para seguir. Alterar a privacidade também converte as
          audiências Público e Seguidores do seu conteúdo.
        </p>
        <AppButton type="submit" variant="primary" :loading="busy" :disabled="!canWrite()"
          >Salvar perfil</AppButton
        >
      </form>
    </AsyncState>
    <section v-else-if="tab === 'aparencia'" class="content-pad stack">
      <FormField v-slot="{ control }" label="Tema">
        <AppSelect v-bind="control" :model-value="theme" @update:model-value="changeTheme">
          <option value="auto">Automático, conforme o sistema</option>
          <option value="light">Claro</option>
          <option value="dark">Escuro</option>
        </AppSelect>
      </FormField>
    </section>
    <CloseFriendsPanel v-else-if="tab === 'amigos'" />
    <FollowRequestsPanel v-else-if="tab === 'solicitacoes'" />
    <section v-else-if="tab === 'bloqueios'">
      <p class="content-pad muted small">
        Desbloquear uma conta não restaura follows ou associações.
      </p>
      <AsyncState
        :loading="blocks.isPending.value"
        :error="blocks.error.value"
        :empty="!blocks.data.value?.data.length"
        empty-title="Nenhuma conta bloqueada"
        @retry="blocks.refetch()"
      >
        <div v-for="item in blocks.data.value?.data" :key="item.id" class="row row-top">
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
    <section v-else class="content-pad stack">
      <h2>Alterar senha</h2>
      <p class="muted small">Trocar a senha encerra todos os acessos, incluindo esta sessão.</p>
      <form class="stack" @submit.prevent="changePassword">
        <FormField v-slot="{ control }" label="Senha atual" name="current_password" :error="error">
          <AppInput
            v-bind="control"
            v-model="password.current_password"
            type="password"
            required
            autocomplete="current-password"
          />
        </FormField>
        <FormField v-slot="{ control }" label="Nova senha" name="password" :error="error">
          <AppInput
            v-bind="control"
            v-model="password.password"
            type="password"
            required
            minlength="8"
            autocomplete="new-password"
          />
        </FormField>
        <FormField
          v-slot="{ control }"
          label="Confirme a nova senha"
          name="password_confirmation"
          :error="error"
        >
          <AppInput
            v-bind="control"
            v-model="password.password_confirmation"
            type="password"
            required
            minlength="8"
            autocomplete="new-password"
          />
        </FormField>
        <AppButton type="submit" variant="primary" :loading="busy">Alterar senha</AppButton>
      </form>
      <h2>Todos os dispositivos</h2>
      <AppButton type="button" variant="danger" :disabled="busy" @click="leaveAll"
        >Encerrar todas as sessões</AppButton
      >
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
      <AppButton type="button" :disabled="busy" @click="privacyConfirmation = false"
        >Cancelar</AppButton
      >
      <AppButton type="button" variant="primary" :loading="busy" @click="confirmPrivacy"
        >Confirmar alteração</AppButton
      >
    </div>
  </ConfirmDialog>
</template>
