<script setup lang="ts">
import { useProfileRelationships } from './useProfileRelationships';
import PageHeading from '../../components/ui/PageHeading.vue';
import ButtonLink from '../../components/ui/ButtonLink.vue';
import AppTabs from '../../components/ui/AppTabs.vue';
import { useProfileQuery, useProfileListsQuery, useProfilePeopleQuery } from './queries';

import AppButton from '../../components/ui/AppButton.vue';

import { computed, ref } from 'vue';
import { useRoute } from 'vue-router';

import { score, statusLabel } from '../../lib/format';
import { profileLabels } from './privacy';
import { currentUser, canWrite } from '../auth/session';

import AvatarImage from '../../components/ui/AvatarImage.vue';
import CoverImage from '../../components/ui/CoverImage.vue';
import AsyncState from '../../components/ui/AsyncState.vue';
import FieldErrors from '../../components/ui/FieldErrors.vue';
import PaginationBar from '../../components/ui/PaginationBar.vue';
import ConfirmDialog from '../../components/ui/ConfirmDialog.vue';
const route = useRoute(),
  id = Number(route.params.id);
const profile = useProfileQuery(id);
const owner = computed(() => id === currentUser.value?.id);
const section = ref<'lists' | 'followers' | 'following'>('lists'),
  currentPage = ref(1);
const lists = useProfileListsQuery(id, currentPage, profile, section);
const people = useProfilePeopleQuery(id, currentPage, profile, section);
const {
  busy,
  error,
  blocking,
  removingFollower,
  follow,
  addCloseFriend,
  block,
  removeFollower,
  leaveAudience,
} = useProfileRelationships(id, profile);
</script>
<template>
  <PageHeading>
    <h1>Perfil</h1>
    <ButtonLink
      v-if="owner"
      to="/configuracoes"
      class="small justify-start border-0 p-0"
      variant="ghost"
      >Editar perfil</ButtonLink
    >
  </PageHeading>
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
        <AppButton
          v-if="
            profile.data.value.viewer_is_close_friend &&
            profile.data.value.viewer_close_friend_membership_id
          "
          class="small"
          :disabled="busy || !canWrite()"
          @click="leaveAudience"
          variant="ghost"
        >
          Sair desta audiência de amigos próximos
        </AppButton>
        <div v-if="!owner" class="actions">
          <AppButton
            :variant="
              !profile.data.value.viewer_follows && !profile.data.value.viewer_follow_requested
                ? 'primary'
                : 'default'
            "
            :disabled="busy || !canWrite()"
            @click="follow"
          >
            {{
              profile.data.value.viewer_follows
                ? 'Seguindo — deixar de seguir'
                : profile.data.value.viewer_follow_requested
                  ? 'Solicitado — cancelar'
                  : 'Seguir'
            }}</AppButton
          ><AppButton
            v-if="profile.data.value.follows_viewer"
            class="small"
            :disabled="busy || !canWrite()"
            @click="addCloseFriend"
            variant="ghost"
          >
            Adicionar aos amigos próximos</AppButton
          ><AppButton
            class="small"
            :disabled="busy || !canWrite()"
            @click="blocking = true"
            variant="ghost"
          >
            Bloquear
          </AppButton>
        </div>
        <template v-if="profile.data.value.can_view_content"
          ><p v-if="profile.data.value.bio" class="body-text">{{ profile.data.value.bio }}</p>
          <span v-if="profile.data.value.visibility" class="badge">{{
            profileLabels[profile.data.value.visibility]
          }}</span>
          <div class="actions small">
            <AppButton
              @click="
                section = 'followers';
                currentPage = 1;
              "
              variant="ghost"
            >
              {{ profile.data.value.followers_count ?? 0 }} seguidores</AppButton
            ><AppButton
              @click="
                section = 'following';
                currentPage = 1;
              "
              variant="ghost"
            >
              {{ profile.data.value.following_count ?? 0 }} seguindo
            </AppButton>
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
        ><AppTabs label="Conteúdo do perfil">
          <button
            :tabindex="section === 'lists' ? 0 : -1"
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
            :tabindex="section === 'followers' ? 0 : -1"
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
            :tabindex="section === 'following' ? 0 : -1"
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
        </AppTabs>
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
              ><AppButton
                v-if="owner && section === 'followers'"
                class="small"
                :disabled="busy || !canWrite()"
                @click="removingFollower = person"
                variant="ghost"
              >
                Remover seguidor
              </AppButton>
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
      <AppButton :disabled="busy" @click="blocking = false">Cancelar</AppButton
      ><AppButton :disabled="busy" @click="block" variant="danger">Bloquear</AppButton>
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
      <AppButton :disabled="busy" @click="removingFollower = undefined">Cancelar</AppButton
      ><AppButton :disabled="busy" @click="removeFollower" variant="danger"
        >Remover seguidor</AppButton
      >
    </div></ConfirmDialog
  >
</template>
