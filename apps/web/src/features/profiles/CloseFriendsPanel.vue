<script setup lang="ts">
import { computed, ref } from 'vue';
import { useQuery } from '@tanstack/vue-query';
import type { Membership } from '../../types/api';
import { page, send } from '../../lib/http';
import { resetSocialCache } from '../../lib/query';
import { useAction } from '../../lib/action';
import { canWrite } from '../auth/session';
import AsyncState from '../../components/ui/AsyncState.vue';
import PaginationBar from '../../components/ui/PaginationBar.vue';
import FieldErrors from '../../components/ui/FieldErrors.vue';
import AvatarImage from '../../components/ui/AvatarImage.vue';
const view = ref<'members' | 'received' | 'sent'>('members'),
  currentPage = ref(1);
const endpoint = computed(() =>
  view.value === 'members' ? '/me/close-friends' : '/me/close-friend-invitations',
);
const members = useQuery({
  queryKey: ['relationships', 'close-friends', view, currentPage],
  queryFn: ({ signal }) =>
    page<Membership>(
      endpoint.value,
      { page: currentPage.value, ...(view.value === 'members' ? {} : { direction: view.value }) },
      signal,
    ),
});
const { busy, error, run } = useAction();
async function decide(item: Membership, decision: 'accepted' | 'declined') {
  await run(async () => {
    await send('patch', `/close-friend-invitations/${item.id}`, { decision });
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
    Você convida pessoas para acessar sua audiência. Aceitar um convite não cria follow nem acesso
    no sentido contrário.
  </p>
  <div class="tabs" role="tablist" aria-label="Amigos próximos">
    <button
      v-for="(text, key) in { members: 'Minha audiência', received: 'Recebidos', sent: 'Enviados' }"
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
      {{ text }}
    </button>
  </div>
  <FieldErrors :error="error" />
  <div id="friends-content" role="tabpanel" :aria-labelledby="`friends-${view}`">
    <AsyncState
      :loading="members.isPending.value"
      :error="members.error.value"
      :empty="!members.data.value?.data.length"
      empty-title="Nenhuma associação nesta seção"
      @retry="members.refetch()"
      ><article v-for="item in members.data.value?.data" :key="item.id" class="row">
        <div class="person">
          <AvatarImage
            :name="(view === 'received' ? item.owner : item.member)?.name || 'Pessoa'"
            :src="(view === 'received' ? item.owner : item.member)?.avatar"
          /><RouterLink :to="`/perfil/${view === 'received' ? item.owner_id : item.member_id}`">{{
            (view === 'received' ? item.owner : item.member)?.name || 'Ver perfil'
          }}</RouterLink>
        </div>
        <div class="actions" style="margin-top: 12px">
          <template v-if="view === 'received'"
            ><button
              class="button primary"
              :disabled="busy || !canWrite()"
              @click="decide(item, 'accepted')"
            >
              Aceitar</button
            ><button :disabled="busy || !canWrite()" @click="decide(item, 'declined')">
              Recusar
            </button></template
          ><button
            v-else
            class="text-button danger small"
            :disabled="busy || !canWrite()"
            @click="remove(item)"
          >
            {{ view === 'sent' ? 'Cancelar convite' : 'Remover da minha audiência' }}
          </button>
        </div>
      </article>
      <PaginationBar :meta="members.data.value?.meta" @change="currentPage = $event"
    /></AsyncState>
  </div>
</template>
