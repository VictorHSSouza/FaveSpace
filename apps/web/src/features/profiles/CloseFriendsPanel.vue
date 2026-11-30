<script setup lang="ts">
import { useCloseFriendsActions } from './useCloseFriendsActions';
import AppTabs from '../../components/ui/AppTabs.vue';
import { useCloseFriendsQuery, useCloseCandidatesQuery } from './queries';

import AppButton from '../../components/ui/AppButton.vue';

import { ref } from 'vue';

import { canWrite } from '../auth/session';
import AsyncState from '../../components/ui/AsyncState.vue';
import PaginationBar from '../../components/ui/PaginationBar.vue';
import FieldErrors from '../../components/ui/FieldErrors.vue';
import AvatarImage from '../../components/ui/AvatarImage.vue';
const view = ref<'members' | 'followers'>('members');
const currentPage = ref(1);
const members = useCloseFriendsQuery(currentPage, view);
const followers = useCloseCandidatesQuery(currentPage, view);
const { busy, error, add, remove } = useCloseFriendsActions(view, currentPage);
</script>
<template>
  <p class="py-6 text-xs text-muted">
    Adicione seguidores à sua audiência de amigos próximos. A inclusão é direta, sem convite ou
    notificação, e não cria acesso no sentido contrário.
  </p>
  <AppTabs label="Amigos próximos">
    <button
      :tabindex="view === key ? 0 : -1"
      v-for="(label, key) in { members: 'Minha audiência', followers: 'Adicionar seguidores' }"
      :id="`friends-${key}`"
      :key="key"
      role="tab"
      aria-controls="friends-content"
      :aria-selected="view === key"
      @click="
        view = key;
        currentPage = 1;
      "
    >
      {{ label }}
    </button>
  </AppTabs>
  <FieldErrors :error="error" />
  <div id="friends-content" role="tabpanel" :aria-labelledby="`friends-${view}`">
    <AsyncState
      v-if="view === 'members'"
      :loading="members.isPending.value"
      :error="members.error.value"
      :empty="!members.data.value?.data.length"
      empty-title="Nenhum amigo próximo"
      @retry="members.refetch()"
    >
      <article
        v-for="item in members.data.value?.data"
        :key="item.id"
        class="flex flex-wrap items-center items-start justify-between gap-3 border-b border-line py-5 hover:bg-subtle [&>.person]:flex-1 [&>div]:min-w-0"
      >
        <RouterLink class="flex min-w-0 items-center gap-3" :to="`/perfil/${item.member_id}`"
          ><AvatarImage
            :name="item.member?.name || 'Pessoa'"
            :src="item.member?.avatar"
          /><strong>{{ item.member?.name || 'Ver perfil' }}</strong></RouterLink
        ><AppButton
          class="text-xs"
          :disabled="busy || !canWrite()"
          @click="remove(item)"
          variant="ghost"
        >
          Remover da minha audiência
        </AppButton>
      </article>
      <PaginationBar :meta="members.data.value?.meta" @change="currentPage = $event" />
    </AsyncState>
    <AsyncState
      v-else
      :loading="followers.isPending.value"
      :error="followers.error.value"
      :empty="!followers.data.value?.data.length"
      empty-title="Nenhum seguidor disponível"
      @retry="followers.refetch()"
    >
      <article
        v-for="person in followers.data.value?.data"
        :key="person.id"
        class="flex flex-wrap items-center items-start justify-between gap-3 border-b border-line py-5 hover:bg-subtle [&>.person]:flex-1 [&>div]:min-w-0"
      >
        <RouterLink class="flex min-w-0 items-center gap-3" :to="`/perfil/${person.id}`"
          ><AvatarImage :name="person.name" :src="person.avatar" /><strong>{{
            person.name
          }}</strong></RouterLink
        ><AppButton :disabled="busy || !canWrite()" @click="add(person)">Adicionar</AppButton>
      </article>
      <PaginationBar :meta="followers.data.value?.meta" @change="currentPage = $event" />
    </AsyncState>
  </div>
</template>
