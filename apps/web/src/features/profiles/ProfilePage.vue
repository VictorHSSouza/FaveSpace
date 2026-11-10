<script setup lang="ts">
import { ref, computed } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { useQuery } from '@tanstack/vue-query';
import { UserPlus, UserCheck, Settings, ShieldBan, ArrowUpRight } from 'lucide-vue-next';
import { currentUser } from '../auth/session';
import { resource, page, send, message } from '../../lib/http';
import { queryClient } from '../../lib/query';
import { notify } from '../../lib/feedback';
import { statusLabel, score } from '../../lib/format';
import type { User, ListEntry } from '../../types/api';
import AvatarImage from '../../components/ui/AvatarImage.vue';
import AsyncState from '../../components/ui/AsyncState.vue';
import PaginationBar from '../../components/ui/PaginationBar.vue';
import ConfirmDialog from '../../components/ui/ConfirmDialog.vue';
const route = useRoute(),
  router = useRouter(),
  id = Number(route.params.id);
const own = computed(() => id === currentUser.value?.id),
  tab = ref('lists'),
  number = ref(1),
  busy = ref(false),
  blocking = ref(false);
const profile = useQuery({
  queryKey: ['profile', id],
  queryFn: ({ signal }) => resource<User>(`/profile/${id}`, signal),
});
const lists = useQuery({
  queryKey: ['lists', 'profile', id, number],
  queryFn: ({ signal }) =>
    page<ListEntry>(`/anime/users/${id}/lists`, { page: number.value }, signal),
  enabled: computed(() => !!profile.data.value && tab.value === 'lists'),
});
const people = useQuery({
  queryKey: ['people', id, tab, number],
  queryFn: ({ signal }) => page<User>(`/users/${id}/${tab.value}`, { page: number.value }, signal),
  enabled: computed(() => !!profile.data.value && tab.value !== 'lists'),
});
async function follow() {
  busy.value = true;
  try {
    await send(profile.data.value?.viewer_follows ? 'delete' : 'post', `/users/${id}/follow`);
    await profile.refetch();
    await queryClient.invalidateQueries({ queryKey: ['feed'] });
    await queryClient.invalidateQueries({ queryKey: ['people'] });
  } catch (error) {
    notify(message(error), true);
  } finally {
    busy.value = false;
  }
}
async function block() {
  busy.value = true;
  try {
    await send('post', `/users/${id}/block`);
    await queryClient.cancelQueries();
    queryClient.clear();
    blocking.value = false;
    await router.push('/inicio');
    notify('Conta bloqueada. Você pode gerenciar bloqueios nas configurações.');
  } catch (error) {
    notify(message(error), true);
  } finally {
    busy.value = false;
  }
}
</script>
<template>
  <AsyncState
    :loading="profile.isPending.value"
    :error="profile.error.value"
    @retry="profile.refetch()"
    ><template v-if="profile.data.value"
      ><section class="profile-header panel">
        <div class="profile-banner"><span>SEU JEITO DE VER O MUNDO.</span>✦</div>
        <div class="profile-content">
          <AvatarImage :name="profile.data.value.name" :src="profile.data.value.avatar" />
          <div>
            <h1>{{ profile.data.value.name }}</h1>
            <p class="muted">
              {{
                profile.data.value.username
                  ? `@${profile.data.value.username}`
                  : 'Um universo de histórias para compartilhar'
              }}
            </p>
          </div>
          <RouterLink v-if="own" class="button secondary" to="/configuracoes"
            ><Settings :size="16" />Editar perfil</RouterLink
          >
          <div v-else class="actions">
            <button
              class="button"
              :disabled="busy"
              :aria-pressed="!!profile.data.value.viewer_follows"
              :aria-label="`${profile.data.value.viewer_follows ? 'Deixar de seguir' : 'Seguir'} ${profile.data.value.name}`"
              @click="follow"
            >
              <UserCheck v-if="profile.data.value.viewer_follows" :size="17" /><UserPlus
                v-else
                :size="17"
              />{{ profile.data.value.viewer_follows ? 'Seguindo' : 'Seguir' }}</button
            ><button class="icon-button" aria-label="Bloquear conta" @click="blocking = true">
              <ShieldBan :size="19" />
            </button>
          </div>
        </div>
        <p v-if="profile.data.value.bio" class="profile-bio prose">{{ profile.data.value.bio }}</p>
        <div class="profile-stats">
          <button
            @click="
              tab = 'followers';
              number = 1;
            "
          >
            <strong>{{ profile.data.value.followers_count }}</strong> seguidores</button
          ><button
            @click="
              tab = 'following';
              number = 1;
            "
          >
            <strong>{{ profile.data.value.following_count }}</strong> seguindo
          </button>
        </div>
      </section>
      <div class="tabs page-tabs">
        <button
          :class="{ selected: tab === 'lists' }"
          @click="
            tab = 'lists';
            number = 1;
          "
        >
          Listas públicas</button
        ><button
          :class="{ selected: tab === 'followers' }"
          @click="
            tab = 'followers';
            number = 1;
          "
        >
          Seguidores</button
        ><button
          :class="{ selected: tab === 'following' }"
          @click="
            tab = 'following';
            number = 1;
          "
        >
          Seguindo
        </button>
      </div>
      <AsyncState
        v-if="tab === 'lists'"
        :loading="lists.isPending.value"
        :error="lists.error.value"
        :empty="!lists.data.value?.data.length"
        title="Ainda não há listas públicas"
        @retry="lists.refetch()"
        ><RouterLink
          v-for="entry in lists.data.value?.data"
          :key="entry.id"
          :to="`/listas/${entry.id}`"
          class="panel profile-list"
          ><div>
            <h2>{{ entry.franchise.title }}</h2>
            <p class="muted">
              {{ statusLabel(entry.status?.status) }} · {{ score(entry.score) }}/10
            </p>
          </div>
          <ArrowUpRight :size="18" /></RouterLink
        ><PaginationBar
          v-if="lists.data.value"
          :current="number"
          :last="lists.data.value.meta.last_page"
          @change="number = $event" /></AsyncState
      ><AsyncState
        v-else
        :loading="people.isPending.value"
        :error="people.error.value"
        :empty="!people.data.value?.data.length"
        title="Novas conexões estão por vir"
        @retry="people.refetch()"
        ><RouterLink
          v-for="person in people.data.value?.data"
          :key="person.id"
          :to="`/perfil/${person.id}`"
          class="panel profile-list"
          ><AvatarImage :name="person.name" :src="person.avatar" /><strong>{{ person.name }}</strong
          ><span class="muted">{{ person.username ? `@${person.username}` : '' }}</span
          ><ArrowUpRight :size="17" /></RouterLink
        ><PaginationBar
          v-if="people.data.value"
          :current="number"
          :last="people.data.value.meta.last_page"
          @change="number = $event" /></AsyncState></template></AsyncState
  ><ConfirmDialog
    :open="blocking"
    title="Bloquear esta conta?"
    :busy="busy"
    @close="blocking = false"
    @confirm="block"
    ><p>
      Vocês deixarão de se seguir e não poderão acessar ou interagir com o conteúdo um do outro.
    </p></ConfirmDialog
  >
</template>
