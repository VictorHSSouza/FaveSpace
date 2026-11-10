<script setup lang="ts">
import { ref } from 'vue';
import { useQuery } from '@tanstack/vue-query';
import { useRouter } from 'vue-router';
import { Bell, ArrowUpRight } from 'lucide-vue-next';
import { page, send, message } from '../../lib/http';
import { notify } from '../../lib/feedback';
import { date } from '../../lib/format';
import type { SocialNotification } from '../../types/api';
import AsyncState from '../../components/ui/AsyncState.vue';
import PaginationBar from '../../components/ui/PaginationBar.vue';
const router = useRouter(),
  number = ref(1),
  busy = ref(false);
const notifications = useQuery({
  queryKey: ['notifications', number],
  queryFn: ({ signal }) =>
    page<SocialNotification>('/notifications', { page: number.value }, signal),
  refetchInterval: 60_000,
  refetchIntervalInBackground: false,
});
function label(item: SocialNotification) {
  return (
    {
      comment: 'Uma nova opinião chegou à sua conversa.',
      like: 'Sua review recebeu uma curtida.',
      share: 'Sua review foi compartilhada.',
      favorite: 'Sua lista ganhou um novo favorito.',
    }[item.data.action || ''] || 'Tem novidade no seu universo.'
  );
}
async function open(item: SocialNotification) {
  busy.value = true;
  try {
    if (!item.read_at) {
      await send('patch', `/notifications/${item.id}`);
      await notifications.refetch();
    }
  } catch (error) {
    notify(message(error), true);
  } finally {
    busy.value = false;
  }
  const target = item.data.review_id
    ? `/reviews/${item.data.review_kind}/${item.data.review_id}`
    : item.data.catalog_list_id
      ? `/listas/${item.data.catalog_list_id}`
      : item.data.actor_id
        ? `/perfil/${item.data.actor_id}`
        : undefined;
  if (target) await router.push(target);
}
</script>
<template>
  <div class="page-heading">
    <div>
      <span class="eyebrow"><Bell :size="15" />AS CONEXÕES CONTINUAM</span>
      <h1>Novidades no <em>seu universo.</em></h1>
      <p class="subtitle">
        Pequenos sinais de que suas histórias estão encontrando outras pessoas.
      </p>
    </div>
  </div>
  <AsyncState
    :loading="notifications.isPending.value"
    :error="notifications.error.value"
    :empty="!notifications.data.value?.data.length"
    title="Tudo tranquilo por aqui"
    description="Quando alguém interagir com você, a novidade aparece neste espaço."
    @retry="notifications.refetch()"
    ><button
      v-for="item in notifications.data.value?.data"
      :key="item.id"
      :class="['panel notification-card', { unread: !item.read_at }]"
      :disabled="busy"
      @click="open(item)"
    >
      <span class="notification-icon"><Bell :size="20" /></span
      ><span
        ><strong>{{ label(item) }}</strong
        ><small>{{ date(item.created_at) }} · {{ item.read_at ? 'Lida' : 'Nova' }}</small></span
      ><ArrowUpRight :size="19" /></button
    ><PaginationBar
      v-if="notifications.data.value"
      :current="number"
      :last="notifications.data.value.meta.last_page"
      @change="number = $event"
  /></AsyncState>
</template>
