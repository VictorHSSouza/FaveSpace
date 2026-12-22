<script setup lang="ts">
import { computed, ref } from 'vue';
import { useRoute, useRouter } from 'vue-router';
import { notificationApi } from '@/api';
import type { AppNotification } from '@/api/types';
import { useAsync } from '@/composables/useAsync';
import { useNotifications } from '@/composables/useNotifications';
import { groupFollowers } from '@/lib/notifications';
import AsyncState from '@/components/ui/AsyncState.vue';
import BaseButton from '@/components/ui/BaseButton.vue';
import PageHero from '@/components/ui/PageHero.vue';
import PaginationBar from '@/components/ui/PaginationBar.vue';
import NotificationItem from '@/components/social/NotificationItem.vue';

const route = useRoute();
const router = useRouter();
const page = computed(() => Math.max(1, Number(route.query.page) || 1));

const list = useAsync((signal) => notificationApi.list(page.value, signal), { watch: [page] });
const { unread, markRead, markAllRead, refresh } = useNotifications();

// `useAsync` guarda os dados de forma rasa: o "lida" local fica num conjunto à parte.
const read = ref(new Set<string>());
const items = computed(() =>
  (list.data.value?.data ?? []).map((item) =>
    read.value.has(item.id) && !item.read_at
      ? { ...item, read_at: new Date().toISOString() }
      : item,
  ),
);

function open(item: AppNotification) {
  if (item.read_at) return;
  read.value = new Set(read.value).add(item.id);
  void markRead(item.id);
}

async function readAll() {
  read.value = new Set(items.value.map((item) => item.id));
  await markAllRead();
  void refresh();
}
</script>

<template>
  <section class="flex flex-col divide-y divide-line page-x py-8 md:py-10">
    <PageHero
      eyebrow="Notificações"
      title="O que rolou por aqui."
      subtitle="Curtidas, comentários, seguidores e novidades de quem você acompanha."
    >
      <template #actions>
        <BaseButton v-if="unread" icon="check" variant="outline" @click="readAll">
          Marcar todas como lidas
        </BaseButton>
        <BaseButton :to="{ name: 'push-settings' }" icon="bell" variant="outline">
          Avisar no aparelho
        </BaseButton>
      </template>
    </PageHero>

    <div class="flex flex-col gap-8 py-8">
      <AsyncState
        :loading="list.loading.value && !list.data.value"
        :error="list.error.value"
        :empty="!items.length"
        mascot="violet"
        empty-text="Nada por aqui ainda. Quando alguém curtir, comentar ou seguir você, aparece aqui."
        @retry="list.reload"
      >
        <ul class="flex flex-col gap-1">
          <NotificationItem
            v-for="group in groupFollowers(items)"
            :key="group[0]!.id"
            :items="group"
            @open="open"
          />
        </ul>
      </AsyncState>
      <PaginationBar
        v-if="list.data.value"
        :page="list.data.value.meta.current_page"
        :last-page="list.data.value.meta.last_page"
        @change="router.replace({ query: { page: $event } })"
      />
    </div>
  </section>
</template>
