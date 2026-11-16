<script setup lang="ts">
import { computed, ref } from 'vue';
import { useQuery } from '@tanstack/vue-query';
import { useRoute, useRouter } from 'vue-router';
import type { Profile, ListEntry, FollowState } from '../../types/api';
import { resource, page, send } from '../../lib/http';
import { useAction } from '../../lib/action';
import { resetSocialCache } from '../../lib/query';
import { score, statusLabel } from '../../lib/format';
import { profileLabels } from './privacy';
import { currentUser, canWrite } from '../auth/session';
import { notify } from '../../lib/feedback';
import AvatarImage from '../../components/ui/AvatarImage.vue';
import CoverImage from '../../components/ui/CoverImage.vue';
import AsyncState from '../../components/ui/AsyncState.vue';
import FieldErrors from '../../components/ui/FieldErrors.vue';
import PaginationBar from '../../components/ui/PaginationBar.vue';
import ConfirmDialog from '../../components/ui/ConfirmDialog.vue';
const route = useRoute(),
  router = useRouter(),
  id = Number(route.params.id);
const profile = useQuery({
  queryKey: ['profile', id],
  queryFn: ({ signal }) => resource<Profile>(`/profile/${id}`, signal),
});
const owner = computed(() => id === currentUser.value?.id);
const section = ref<'lists' | 'followers' | 'following'>('lists'),
  currentPage = ref(1),
  blocking = ref(false);
const removingFollower = ref<Profile>();
const { busy, error, run } = useAction();
const lists = useQuery({
  queryKey: ['profile-lists', id, currentPage],
  queryFn: ({ signal }) =>
    page<ListEntry>(`/anime/users/${id}/lists`, { page: currentPage.value }, signal),
  enabled: computed(
    () =>
      profile.data.value?.can_view_content === true &&
      section.value === 'lists' &&
      !profile.error.value,
  ),
});
const people = useQuery({
  queryKey: ['relationships', id, section, currentPage],
  queryFn: ({ signal }) =>
    page<Profile>(`/users/${id}/${section.value}`, { page: currentPage.value }, signal),
  enabled: computed(
    () =>
      profile.data.value?.can_view_content === true &&
      section.value !== 'lists' &&
      !profile.error.value,
  ),
});
async function follow() {
  await run(async () => {
    if (profile.data.value?.viewer_follows || profile.data.value?.viewer_follow_requested) {
      await send('delete', `/users/${id}/follow`);
    } else {
      const result = await send<{ data: FollowState }>('post', `/users/${id}/follow`);
      notify(
        result.data.status === 'requested'
          ? 'Solicitação enviada.'
          : 'Você começou a seguir esta pessoa.',
      );
    }
    await resetSocialCache();
  });
}
async function addCloseFriend() {
  await run(async () => {
    await send('post', `/users/${id}/close-friends`);
    notify('Pessoa adicionada aos seus amigos próximos.');
    await resetSocialCache();
  });
}
async function block() {
  await run(async () => {
    await send('post', `/users/${id}/block`);
    blocking.value = false;
    await router.replace('/inicio');
    await resetSocialCache();
  });
}
async function removeFollower() {
  if (!removingFollower.value) return;
  await run(async () => {
    await send('delete', `/me/followers/${removingFollower.value!.id}`);
    removingFollower.value = undefined;
    await resetSocialCache();
  });
}
async function leaveAudience() {
  const membership = profile.data.value?.viewer_close_friend_membership_id;
  if (!membership) return;
  await run(async () => {
    await send('delete', `/close-friends/${membership}`);
    await resetSocialCache();
  });
}
</script>
<template>
  <header class="page-heading">
    <h1>Perfil</h1>
    <RouterLink v-if="owner" to="/configuracoes" class="text-button small"
      >Editar perfil</RouterLink
    >
  </header>
  <AsyncState
    :loading="profile.isPending.value"
    :error="profile.error.value"
    @retry="profile.refetch()"
    ><template v-if="profile.data.value"
      ><section class="content-pad stack profile-header">
        <div class="person">
          <AvatarImage :name="profile.data.value.name" :src="profile.data.value.avatar" />
          <div>
            <h2>{{ profile.data.value.name }}</h2>
            <p v-if="profile.data.value.username" class="muted small">
              @{{ profile.data.value.username }}
            </p>
          </div>
        </div>
        <FieldErrors :error="error" />
        <p
          v-if="profile.data.value.viewer_follows && profile.data.value.follows_viewer"
          class="badge"
        >
          Vocês se seguem
        </p>
        <p v-else-if="profile.data.value.follows_viewer" class="badge">Segue você</p>
        <p v-if="profile.data.value.viewer_is_close_friend" class="badge">
          Você faz parte da audiência de amigos próximos desta pessoa.
        </p>
        <button
          v-if="
            profile.data.value.viewer_is_close_friend &&
            profile.data.value.viewer_close_friend_membership_id
          "
          class="text-button small"
          :disabled="busy || !canWrite()"
          @click="leaveAudience"
        >
          Sair desta audiência de amigos próximos
        </button>
        <div v-if="!owner" class="actions">
          <button
            class="button"
            :class="{
              primary:
                !profile.data.value.viewer_follows && !profile.data.value.viewer_follow_requested,
            }"
            :disabled="busy || !canWrite()"
            @click="follow"
          >
            {{
              profile.data.value.viewer_follows
                ? 'Seguindo — deixar de seguir'
                : profile.data.value.viewer_follow_requested
                  ? 'Solicitado — cancelar'
                  : 'Seguir'
            }}</button
          ><button
            v-if="profile.data.value.follows_viewer"
            class="text-button small"
            :disabled="busy || !canWrite()"
            @click="addCloseFriend"
          >
            Adicionar aos amigos próximos</button
          ><button
            class="text-button danger small"
            :disabled="busy || !canWrite()"
            @click="blocking = true"
          >
            Bloquear
          </button>
        </div>
        <template v-if="profile.data.value.can_view_content"
          ><p v-if="profile.data.value.bio" class="body-text">{{ profile.data.value.bio }}</p>
          <span v-if="profile.data.value.visibility" class="badge">{{
            profileLabels[profile.data.value.visibility]
          }}</span>
          <div class="actions small">
            <button
              class="text-button"
              @click="
                section = 'followers';
                currentPage = 1;
              "
            >
              {{ profile.data.value.followers_count ?? 0 }} seguidores</button
            ><button
              class="text-button"
              @click="
                section = 'following';
                currentPage = 1;
              "
            >
              {{ profile.data.value.following_count ?? 0 }} seguindo
            </button>
          </div></template
        >
        <p v-else class="muted">
          Este perfil é privado.
          {{
            profile.data.value.viewer_follow_requested
              ? 'Sua solicitação aguarda aprovação.'
              : 'Siga esta pessoa para solicitar acesso.'
          }}
        </p>
      </section>
      <template v-if="profile.data.value.can_view_content"
        ><div class="tabs" role="tablist" aria-label="Conteúdo do perfil">
          <button
            id="profile-lists"
            role="tab"
            aria-controls="profile-content"
            :aria-selected="section === 'lists'"
            @click="
              section = 'lists';
              currentPage = 1;
            "
          >
            Listas</button
          ><button
            id="profile-followers"
            role="tab"
            aria-controls="profile-content"
            :aria-selected="section === 'followers'"
            @click="
              section = 'followers';
              currentPage = 1;
            "
          >
            Seguidores</button
          ><button
            id="profile-following"
            role="tab"
            aria-controls="profile-content"
            :aria-selected="section === 'following'"
            @click="
              section = 'following';
              currentPage = 1;
            "
          >
            Seguindo
          </button>
        </div>
        <div id="profile-content" role="tabpanel" :aria-labelledby="`profile-${section}`">
          <AsyncState
            v-if="section === 'lists'"
            :loading="lists.isPending.value"
            :error="lists.error.value"
            :empty="!lists.data.value?.data.length"
            empty-title="Nenhuma lista acessível"
            @retry="lists.refetch()"
            ><RouterLink
              v-for="entry in lists.data.value?.data"
              :key="entry.id"
              class="row person"
              :to="`/listas/${entry.id}`"
              ><CoverImage :src="entry.franchise.image" :title="entry.franchise.title" />
              <div>
                <h3>{{ entry.franchise.title }}</h3>
                <p class="muted small">
                  {{ statusLabel(entry.status?.status) }} · {{ score(entry.score) }} / 10
                </p>
              </div></RouterLink
            ><PaginationBar
              :meta="lists.data.value?.meta"
              @change="currentPage = $event" /></AsyncState
          ><AsyncState
            v-else
            :loading="people.isPending.value"
            :error="people.error.value"
            :empty="!people.data.value?.data.length"
            empty-title="Nenhuma pessoa acessível"
            @retry="people.refetch()"
            ><div
              v-for="person in people.data.value?.data"
              :key="person.id"
              class="row row-top relationship-row"
            >
              <RouterLink class="person" :to="`/perfil/${person.id}`"
                ><AvatarImage :name="person.name" :src="person.avatar" />
                <div>
                  <h3>{{ person.name }}</h3>
                  <p v-if="person.username" class="muted small">@{{ person.username }}</p>
                </div></RouterLink
              ><button
                v-if="owner && section === 'followers'"
                class="text-button small"
                :disabled="busy || !canWrite()"
                @click="removingFollower = person"
              >
                Remover seguidor
              </button>
            </div>
            <PaginationBar :meta="people.data.value?.meta" @change="currentPage = $event"
          /></AsyncState></div></template></template></AsyncState
  ><ConfirmDialog
    v-if="blocking"
    title="Bloquear esta pessoa?"
    :busy="busy"
    @close="blocking = false"
    ><p>
      Isso remove follows, solicitações e associações de amigos próximos nos dois sentidos.
      Desbloquear não restaura esses vínculos.
    </p>
    <FieldErrors :error="error" />
    <div class="actions" style="margin-top: 18px">
      <button :disabled="busy" @click="blocking = false">Cancelar</button
      ><button class="danger" :disabled="busy" @click="block">Bloquear</button>
    </div></ConfirmDialog
  >
  <ConfirmDialog
    v-if="removingFollower"
    title="Remover seguidor?"
    :busy="busy"
    @close="removingFollower = undefined"
    ><p>
      {{ removingFollower.name }} deixará de seguir você e sairá dos seus amigos próximos. Em perfil
      privado, será necessária uma nova solicitação para voltar a seguir.
    </p>
    <FieldErrors :error="error" />
    <div class="actions">
      <button :disabled="busy" @click="removingFollower = undefined">Cancelar</button
      ><button class="danger" :disabled="busy" @click="removeFollower">Remover seguidor</button>
    </div></ConfirmDialog
  >
</template>
