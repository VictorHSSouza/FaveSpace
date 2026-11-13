<script setup lang="ts">
import { ref } from 'vue';
import { useQuery } from '@tanstack/vue-query';
import { useRouter } from 'vue-router';
import type { SocialNotification } from '../../types/api';
import { page, send } from '../../lib/http';
import { date } from '../../lib/format';
import { changed } from '../../lib/query';
import { useAction } from '../../lib/action';
import { canWrite } from '../auth/session';
import { notificationPath, notificationLabel } from './notification';
import AsyncState from '../../components/ui/AsyncState.vue';
import FieldErrors from '../../components/ui/FieldErrors.vue';
import PaginationBar from '../../components/ui/PaginationBar.vue';
const router = useRouter(),
  currentPage = ref(1),
  notifications = useQuery({
    queryKey: ['notifications', currentPage],
    queryFn: ({ signal }) =>
      page<SocialNotification>('/notifications', { page: currentPage.value }, signal),
  });
const { busy, error, run } = useAction();
async function open(item: SocialNotification) {
  await run(async () => {
    if (!item.read_at && canWrite()) {
      await send('patch', `/notifications/${item.id}`);
      await changed('notifications');
    }
    const path = notificationPath(item);
    if (path) await router.push(path);
  });
}
</script>
<template>
  <header class="page-heading"><h1>Notificações</h1></header>
  <FieldErrors :error="error" /><AsyncState
    :loading="notifications.isPending.value"
    :error="notifications.error.value"
    :empty="!notifications.data.value?.data.length"
    empty-title="Nenhuma notificação acessível"
    @retry="notifications.refetch()"
    ><article v-for="item in notifications.data.value?.data" :key="item.id" class="row">
      <button class="notification-button" :disabled="busy" @click="open(item)">
        <strong>{{ notificationLabel(item) }}</strong
        ><span class="muted small"
          >{{ date(item.created_at) }} · {{ item.read_at ? 'Lida' : 'Não lida' }}</span
        >
      </button>
    </article>
    <PaginationBar :meta="notifications.data.value?.meta" @change="currentPage = $event"
  /></AsyncState>
</template>
<style scoped>
.notification-button {
  display: flex;
  flex-direction: column;
  gap: 6px;
  width: 100%;
  text-align: left;
  border: 0;
  background: none;
  padding: 0;
}
.notification-button strong {
  font-size: 14px;
}
</style>
