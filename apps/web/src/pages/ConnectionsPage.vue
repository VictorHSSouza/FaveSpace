<script setup lang="ts">
import { computed, reactive } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { profileApi } from '@/api';
import type { FollowRequest } from '@/api/types';
import { useAsync } from '@/composables/useAsync';
import { useSession } from '@/composables/useSession';
import { useToast } from '@/composables/useToast';
import { errorMessage } from '@/lib/http';
import { plural, timeAgo } from '@/lib/format';
import AppTabs from '@/components/ui/AppTabs.vue';
import AsyncState from '@/components/ui/AsyncState.vue';
import BaseButton from '@/components/ui/BaseButton.vue';
import PaginationBar from '@/components/ui/PaginationBar.vue';
import PeopleList from '@/components/social/PeopleList.vue';
import UserRow from '@/components/social/UserRow.vue';

/** Sem `id`: as minhas conexões (com a aba de pedidos). Com `id`: as de outra pessoa. */
const props = defineProps<{ id?: string }>();
const session = useSession();
const toast = useToast();
const route = useRoute();
const router = useRouter();

const myId = computed(() => session.user.value?.id);
const userId = computed(() => (props.id ? Number(props.id) : myId.value!));
const isMe = computed(() => userId.value === myId.value);

const profile = useAsync(
  (signal) => profileApi.show(isMe.value ? undefined : userId.value, signal),
  {
    watch: [userId],
  },
);
const canView = computed(() => isMe.value || !!profile.data.value?.can_view_content);

type Tab = 'followers' | 'following' | 'requests';
const slugs: Record<Tab, string> = {
  followers: 'seguidores',
  following: 'seguindo',
  requests: 'pedidos',
};
const tabs = computed(() =>
  (Object.keys(slugs) as Tab[])
    .filter((value) => isMe.value || value !== 'requests')
    .map((value) => ({
      value,
      label: { followers: 'Seguidores', following: 'Seguindo', requests: 'Pedidos' }[value],
    })),
);
const tab = computed<Tab>({
  get: () => tabs.value.find((item) => slugs[item.value] === route.query.aba)?.value ?? 'followers',
  set: (value) => void router.replace({ query: { aba: slugs[value] } }),
});
const page = computed(() => Math.max(1, Number(route.query.page) || 1));
const setPage = (value: number) =>
  void router.replace({ query: { ...route.query, page: value > 1 ? value : undefined } });

// Seguidores ou seguindo (perfis privados só abrem para quem segue).
const people = useAsync(
  (signal) => {
    if (tab.value === 'requests' || !canView.value) return Promise.resolve(null);
    const load = tab.value === 'followers' ? profileApi.followers : profileApi.following;
    return load(userId.value, page.value, signal);
  },
  { watch: [tab, page, userId, canView] },
);

// Pedidos: os que recebi (aceitar/recusar) e os que enviei (cancelar).
const received = useAsync(
  (signal) =>
    tab.value === 'requests' ? profileApi.requests('received', 1, signal) : Promise.resolve(null),
  { watch: [tab] },
);
const sent = useAsync(
  (signal) =>
    tab.value === 'requests' ? profileApi.requests('sent', 1, signal) : Promise.resolve(null),
  { watch: [tab] },
);
const handled = reactive(new Set<number>());
const pending = reactive(new Set<number>());
const visibleReceived = computed(() =>
  (received.data.value?.data ?? []).filter((request) => !handled.has(request.id)),
);
const visibleSent = computed(() =>
  (sent.data.value?.data ?? []).filter((request) => !handled.has(request.id)),
);

async function settle(request: FollowRequest, action: () => Promise<unknown>, message: string) {
  pending.add(request.id);
  try {
    await action();
    handled.add(request.id);
    toast.success(message);
  } catch (error) {
    toast.error(errorMessage(error));
  } finally {
    pending.delete(request.id);
  }
}
const decide = (request: FollowRequest, decision: 'accepted' | 'declined') =>
  settle(
    request,
    () => profileApi.decide(request.id, decision),
    decision === 'accepted'
      ? `${request.requester.name} agora segue você.`
      : `Pedido de ${request.requester.name} recusado.`,
  );
const cancel = (request: FollowRequest) =>
  settle(request, () => profileApi.unfollow(request.target.id), 'Pedido cancelado.');

// Tirar alguém dos meus seguidores: some da lista e o aviso oferece desfazer.
const removed = reactive(new Set<number>());
const visiblePeople = computed(() =>
  (people.data.value?.data ?? []).filter((person) => !removed.has(person.id)),
);
function removeFollower(id: number, name: string) {
  removed.add(id);
  toast.undoable({
    message: `${name} não segue mais você.`,
    commit: () => profileApi.removeFollower(id),
    undo: () => removed.delete(id),
    onError: (error) => {
      removed.delete(id);
      toast.error(errorMessage(error));
    },
  });
}

const profileRoute = computed(() =>
  isMe.value ? { name: 'profile' } : { name: 'profile', params: { id: userId.value } },
);
const emptyText = computed(() => {
  if (tab.value === 'followers')
    return isMe.value ? 'Ninguém segue você ainda.' : 'Nenhum seguidor.';
  return isMe.value ? 'Você ainda não segue ninguém.' : 'Não segue ninguém.';
});
</script>

<template>
  <section class="flex flex-col page-x py-12 md:py-16">
    <AsyncState
      :loading="profile.loading.value && !profile.data.value"
      :error="profile.error.value"
      @retry="profile.reload"
    >
      <template v-if="profile.data.value">
        <nav class="flex items-center gap-2 text-sm text-muted">
          <RouterLink :to="profileRoute" class="tap hover:text-accent">
            ← {{ isMe ? 'Seu perfil' : profile.data.value.name }}
          </RouterLink>
        </nav>
        <h1 class="mt-4 text-3xl font-bold text-ink-strong md:text-5xl">
          {{ isMe ? 'Suas conexões' : `Conexões de ${profile.data.value.name}` }}
        </h1>

        <AppTabs v-model="tab" :tabs="tabs" class="mt-10" />

        <div :id="`panel-${tab}`" role="tabpanel" :aria-labelledby="`tab-${tab}`" class="pt-6">
          <!-- Pedidos -->
          <div v-if="tab === 'requests'" class="flex flex-col gap-12">
            <div class="flex flex-col gap-2">
              <h2 class="text-sm font-bold tracking-widest text-accent uppercase">Recebidos</h2>
              <AsyncState
                :loading="received.loading.value && !received.data.value"
                :error="received.error.value"
                :empty="!visibleReceived.length"
                empty-text="Nenhum pedido para seguir você."
                @retry="received.reload"
              >
                <ul class="flex flex-col">
                  <UserRow
                    v-for="request in visibleReceived"
                    :key="request.id"
                    :person="request.requester"
                    :meta="timeAgo(request.created_at)"
                  >
                    <BaseButton
                      size="sm"
                      :loading="pending.has(request.id)"
                      @click="decide(request, 'accepted')"
                    >
                      Aceitar
                    </BaseButton>
                    <BaseButton
                      size="sm"
                      variant="ghost"
                      :disabled="pending.has(request.id)"
                      @click="decide(request, 'declined')"
                    >
                      Recusar
                    </BaseButton>
                  </UserRow>
                </ul>
              </AsyncState>
            </div>

            <div class="flex flex-col gap-2">
              <h2 class="text-sm font-bold tracking-widest text-accent uppercase">Enviados</h2>
              <AsyncState
                :loading="sent.loading.value && !sent.data.value"
                :error="sent.error.value"
                :empty="!visibleSent.length"
                empty-text="Nenhum pedido aguardando resposta."
                @retry="sent.reload"
              >
                <ul class="flex flex-col">
                  <UserRow
                    v-for="request in visibleSent"
                    :key="request.id"
                    :person="request.target"
                    :meta="`enviado ${timeAgo(request.created_at)}`"
                  >
                    <BaseButton
                      size="sm"
                      variant="outline"
                      :loading="pending.has(request.id)"
                      @click="cancel(request)"
                    >
                      Cancelar pedido
                    </BaseButton>
                  </UserRow>
                </ul>
              </AsyncState>
            </div>
          </div>

          <!-- Seguidores / seguindo -->
          <p v-else-if="!canView" class="py-6 text-muted">
            Este perfil é privado. Siga {{ profile.data.value.name }} para ver quem segue e quem é
            seguido.
          </p>
          <div v-else class="flex flex-col gap-6">
            <p v-if="people.data.value" class="text-sm text-muted tabular-nums" aria-live="polite">
              {{ plural(people.data.value.meta.total - removed.size, 'pessoa', 'pessoas') }}
            </p>
            <AsyncState
              :loading="people.loading.value && !people.data.value"
              :error="people.error.value"
              :empty="!visiblePeople.length"
              :empty-text="emptyText"
              @retry="people.reload"
            >
              <PeopleList
                :people="visiblePeople"
                class="transition-opacity"
                :class="people.loading.value && 'pointer-events-none opacity-60'"
              >
                <template v-if="isMe && tab === 'followers'" #actions="{ person }">
                  <button
                    type="button"
                    class="tap px-2 text-sm text-muted underline-offset-4 hover:text-red-600 hover:underline dark:hover:text-red-400"
                    @click="removeFollower(person.id, person.name)"
                  >
                    Remover
                  </button>
                </template>
              </PeopleList>
            </AsyncState>
            <PaginationBar
              v-if="people.data.value"
              :page="people.data.value.meta.current_page"
              :last-page="people.data.value.meta.last_page"
              @change="setPage"
            />
          </div>
        </div>
      </template>
    </AsyncState>
  </section>
</template>
