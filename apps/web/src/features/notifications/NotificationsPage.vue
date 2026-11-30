<script setup lang="ts">
import { useNotificationActions } from './useNotificationActions';
import PageHeading from '../../components/ui/PageHeading.vue';
import { useNotificationsQuery } from './queries';

import AppButton from '../../components/ui/AppButton.vue';

import { ref } from 'vue';

import { date } from '../../lib/format';

import { notificationLabel } from './notification';
import AsyncState from '../../components/ui/AsyncState.vue';
import FieldErrors from '../../components/ui/FieldErrors.vue';
import PaginationBar from '../../components/ui/PaginationBar.vue';
const currentPage = ref(1),
  notifications = useNotificationsQuery(currentPage);
const { busy, error, open } = useNotificationActions();
</script>
<template>
  <PageHeading><h1>Notificações</h1></PageHeading>
  <FieldErrors :error="error" /><AsyncState
    :loading="notifications.isPending.value"
    :error="notifications.error.value"
    :empty="!notifications.data.value?.data.length"
    empty-title="Nenhuma notificação acessível"
    @retry="notifications.refetch()"
    ><article
      v-for="item in notifications.data.value?.data"
      :key="item.id"
      class="border-b border-line py-5 hover:bg-subtle"
    >
      <AppButton
        class="w-full flex-col items-start gap-1.5 border-0 p-0 text-left [&>strong]:text-sm"
        :disabled="busy"
        @click="open(item)"
      >
        <strong>{{ notificationLabel(item) }}</strong
        ><span class="text-xs text-muted"
          >{{ date(item.created_at) }} · {{ item.read_at ? 'Lida' : 'Não lida' }}</span
        >
      </AppButton>
    </article>
    <PaginationBar :meta="notifications.data.value?.meta" @change="currentPage = $event"
  /></AsyncState>
</template>
