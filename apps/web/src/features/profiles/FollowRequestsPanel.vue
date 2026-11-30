<script setup lang="ts">
import { useFollowRequestActions } from './useFollowRequestActions';
import AppTabs from '../../components/ui/AppTabs.vue';
import { useFollowRequestsQuery } from './queries';

import AppButton from '../../components/ui/AppButton.vue';

import { ref } from 'vue';

import { canWrite } from '../auth/session';
import AsyncState from '../../components/ui/AsyncState.vue';
import PaginationBar from '../../components/ui/PaginationBar.vue';
import FieldErrors from '../../components/ui/FieldErrors.vue';
import AvatarImage from '../../components/ui/AvatarImage.vue';
const direction = ref<'received' | 'sent'>('received');
const currentPage = ref(1);
const requests = useFollowRequestsQuery(direction, currentPage);
const { busy, error, act } = useFollowRequestActions();
</script>
<template>
  <p class="py-6 text-xs text-muted">
    Pedidos pendentes não dão acesso ao perfil privado. Você decide quem pode seguir você.
  </p>
  <AppTabs label="Solicitações de follow">
    <button
      :tabindex="direction === key ? 0 : -1"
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
  </AppTabs>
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
        class="flex flex-wrap items-center items-start justify-between gap-3 border-b border-line py-5 hover:bg-subtle [&>.person]:flex-1 [&>div]:min-w-0"
      >
        <RouterLink
          class="flex min-w-0 items-center gap-3"
          :to="`/perfil/${direction === 'received' ? item.requester_id : item.target_id}`"
          ><AvatarImage
            :name="(direction === 'received' ? item.requester : item.target).name"
            :src="(direction === 'received' ? item.requester : item.target).avatar"
          /><strong>{{
            (direction === 'received' ? item.requester : item.target).name
          }}</strong></RouterLink
        >
        <div class="flex flex-wrap items-center gap-3">
          <template v-if="direction === 'received'"
            ><AppButton
              :disabled="busy || !canWrite()"
              @click="act(item, 'accepted')"
              variant="primary"
            >
              Aceitar</AppButton
            ><AppButton :disabled="busy || !canWrite()" @click="act(item, 'declined')">
              Recusar
            </AppButton></template
          ><AppButton v-else :disabled="busy || !canWrite()" @click="act(item)">
            Cancelar solicitação
          </AppButton>
        </div>
      </article>
      <PaginationBar :meta="requests.data.value?.meta" @change="currentPage = $event" />
    </AsyncState>
  </div>
</template>
