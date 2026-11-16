<script setup lang="ts">
import { ref } from 'vue';
import { useQuery } from '@tanstack/vue-query';
import type { Membership, Profile } from '../../types/api';
import { page, send } from '../../lib/http';
import { resetSocialCache } from '../../lib/query';
import { useAction } from '../../lib/action';
import { currentUser, canWrite } from '../auth/session';
import AsyncState from '../../components/ui/AsyncState.vue';
import PaginationBar from '../../components/ui/PaginationBar.vue';
import FieldErrors from '../../components/ui/FieldErrors.vue';
import AvatarImage from '../../components/ui/AvatarImage.vue';
const view = ref<'members' | 'followers'>('members');
const currentPage = ref(1);
const members = useQuery({
  queryKey: ['relationships', 'close-friends', currentPage],
  queryFn: ({ signal }) =>
    page<Membership>('/me/close-friends', { page: currentPage.value }, signal),
  enabled: () => view.value === 'members',
});
const followers = useQuery({
  queryKey: ['relationships', 'close-candidates', currentPage],
  queryFn: ({ signal }) =>
    page<Profile>(`/users/${currentUser.value!.id}/followers`, { page: currentPage.value }, signal),
  enabled: () => view.value === 'followers' && Boolean(currentUser.value),
});
const { busy, error, run } = useAction();
async function add(person: Profile) {
  await run(async () => {
    await send('post', `/users/${person.id}/close-friends`);
    view.value = 'members';
    currentPage.value = 1;
    await resetSocialCache();
  });
}
async function remove(item: Membership) {
  await run(async () => {
    await send('delete', `/close-friends/${item.id}`);
    await resetSocialCache();
  });
}
</script>
<template>
  <p class="content-pad muted small">
    Adicione seguidores à sua audiência de amigos próximos. A inclusão é direta, sem convite ou
    notificação, e não cria acesso no sentido contrário.
  </p>
  <div class="tabs" role="tablist" aria-label="Amigos próximos">
    <button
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
  </div>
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
        class="row row-top relationship-row"
      >
        <RouterLink class="person" :to="`/perfil/${item.member_id}`"
          ><AvatarImage
            :name="item.member?.name || 'Pessoa'"
            :src="item.member?.avatar"
          /><strong>{{ item.member?.name || 'Ver perfil' }}</strong></RouterLink
        ><button
          class="text-button danger small"
          :disabled="busy || !canWrite()"
          @click="remove(item)"
        >
          Remover da minha audiência
        </button>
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
        class="row row-top relationship-row"
      >
        <RouterLink class="person" :to="`/perfil/${person.id}`"
          ><AvatarImage :name="person.name" :src="person.avatar" /><strong>{{
            person.name
          }}</strong></RouterLink
        ><button :disabled="busy || !canWrite()" @click="add(person)">Adicionar</button>
      </article>
      <PaginationBar :meta="followers.data.value?.meta" @change="currentPage = $event" />
    </AsyncState>
  </div>
</template>
