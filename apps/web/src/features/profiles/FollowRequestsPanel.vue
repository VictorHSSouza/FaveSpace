<script setup lang="ts">
import { ref } from 'vue';
import { useQuery } from '@tanstack/vue-query';
import type { FollowRequest } from '../../types/api';
import { page, send, statusOf } from '../../lib/http';
import { resetSocialCache } from '../../lib/query';
import { useAction } from '../../lib/action';
import { notify } from '../../lib/feedback';
import { canWrite } from '../auth/session';
import AsyncState from '../../components/ui/AsyncState.vue';
import PaginationBar from '../../components/ui/PaginationBar.vue';
import FieldErrors from '../../components/ui/FieldErrors.vue';
import AvatarImage from '../../components/ui/AvatarImage.vue';
const direction = ref<'received' | 'sent'>('received');
const currentPage = ref(1);
const requests = useQuery({
  queryKey: ['relationships', 'follow-requests', direction, currentPage],
  queryFn: ({ signal }) =>
    page<FollowRequest>(
      '/me/follow-requests',
      { direction: direction.value, page: currentPage.value },
      signal,
    ),
});
const { busy, error, run } = useAction();
async function act(item: FollowRequest, decision?: 'accepted' | 'declined') {
  await run(async () => {
    try {
      if (decision) await send('patch', `/follow-requests/${item.id}`, { decision });
      else await send('delete', `/users/${item.target_id}/follow`);
    } catch (failure) {
      if (statusOf(failure) !== 404) throw failure;
      notify('Esta solicitação já foi encerrada.');
    }
    await resetSocialCache();
  });
}
</script>
<template>
  <p class="content-pad muted small">
    Pedidos pendentes não dão acesso ao perfil privado. Você decide quem pode seguir você.
  </p>
  <div class="tabs" role="tablist" aria-label="Solicitações de follow">
    <button
      v-for="(label, key) in { received: 'Recebidas', sent: 'Enviadas' }"
      :id="`requests-${key}`"
      :key="key"
      role="tab"
      aria-controls="requests-content"
      :aria-selected="direction === key"
      @click="
        direction = key;
        currentPage = 1;
      "
    >
      {{ label }}
    </button>
  </div>
  <FieldErrors :error="error" />
  <div id="requests-content" role="tabpanel" :aria-labelledby="`requests-${direction}`">
    <AsyncState
      :loading="requests.isPending.value"
      :error="requests.error.value"
      :empty="!requests.data.value?.data.length"
      empty-title="Nenhuma solicitação pendente"
      @retry="requests.refetch()"
    >
      <article
        v-for="item in requests.data.value?.data"
        :key="item.id"
        class="row row-top relationship-row"
      >
        <RouterLink
          class="person"
          :to="`/perfil/${direction === 'received' ? item.requester_id : item.target_id}`"
          ><AvatarImage
            :name="(direction === 'received' ? item.requester : item.target).name"
            :src="(direction === 'received' ? item.requester : item.target).avatar"
          /><strong>{{
            (direction === 'received' ? item.requester : item.target).name
          }}</strong></RouterLink
        >
        <div class="actions">
          <template v-if="direction === 'received'"
            ><button
              class="button primary"
              :disabled="busy || !canWrite()"
              @click="act(item, 'accepted')"
            >
              Aceitar</button
            ><button :disabled="busy || !canWrite()" @click="act(item, 'declined')">
              Recusar
            </button></template
          ><button v-else :disabled="busy || !canWrite()" @click="act(item)">
            Cancelar solicitação
          </button>
        </div>
      </article>
      <PaginationBar :meta="requests.data.value?.meta" @change="currentPage = $event" />
    </AsyncState>
  </div>
</template>
