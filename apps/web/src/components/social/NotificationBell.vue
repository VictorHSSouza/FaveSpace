<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, ref, watch } from 'vue';
import { useRoute } from 'vue-router';
import { notificationApi } from '@/api';
import type { AppNotification } from '@/api/types';
import { useNotifications } from '@/composables/useNotifications';
import { errorMessage } from '@/lib/http';
import { groupFollowers } from '@/lib/notifications';
import AppIcon from '@/components/ui/AppIcon.vue';
import NotificationItem from './NotificationItem.vue';

const { unread, markRead, markAllRead, refresh } = useNotifications({ poll: true });

const label = computed(() =>
  unread.value
    ? `Notificações (${unread.value} ${unread.value === 1 ? 'não lida' : 'não lidas'})`
    : 'Notificações',
);

const open = ref(false);
const items = ref<AppNotification[]>([]);
const groups = computed(() => groupFollowers(items.value).slice(0, 10));
const loading = ref(false);
const error = ref('');
const root = ref<HTMLElement>();
const panel = ref<HTMLElement>();

async function load() {
  loading.value = true;
  error.value = '';
  try {
    items.value = (await notificationApi.list(1)).data;
    void refresh();
  } catch (reason) {
    error.value = errorMessage(reason);
  } finally {
    loading.value = false;
  }
}

async function toggle() {
  open.value = !open.value;
  if (!open.value) return;
  void load();
  await nextTick();
  panel.value?.focus();
}

function openItem(item: AppNotification) {
  if (!item.read_at) {
    items.value = items.value.map((n) =>
      n.id === item.id ? { ...n, read_at: new Date().toISOString() } : n,
    );
    void markRead(item.id);
  }
}

function readAll() {
  const now = new Date().toISOString();
  items.value = items.value.map((n) => ({ ...n, read_at: n.read_at ?? now }));
  void markAllRead();
}

// Fecha ao navegar, ao clicar fora e com Esc.
const route = useRoute();
watch(
  () => route.fullPath,
  () => (open.value = false),
);
function onPointer(event: PointerEvent) {
  if (open.value && !root.value?.contains(event.target as Node)) open.value = false;
}
document.addEventListener('pointerdown', onPointer);
onBeforeUnmount(() => document.removeEventListener('pointerdown', onPointer));
</script>

<template>
  <div ref="root" class="relative" @keydown.esc="open = false">
    <button
      type="button"
      class="relative rounded-lg p-2 text-ink focus-ring transition-colors hover:bg-hover"
      :aria-label="label"
      :title="label"
      aria-haspopup="dialog"
      :aria-expanded="open"
      aria-controls="notifications-panel"
      @click="toggle"
    >
      <AppIcon name="bell" />
      <span
        v-if="unread"
        class="absolute -end-0.5 -top-0.5 grid h-5 min-w-5 place-items-center rounded-full border-2 border-canvas bg-social px-1 text-[10px] leading-none font-bold text-on-social tabular-nums"
        aria-hidden="true"
      >
        {{ unread > 99 ? '99+' : unread }}
      </span>
    </button>

    <Transition
      enter-from-class="opacity-0 -translate-y-1"
      leave-to-class="opacity-0 -translate-y-1"
      enter-active-class="transition duration-150"
      leave-active-class="transition duration-100"
    >
      <div
        v-if="open"
        id="notifications-panel"
        ref="panel"
        role="dialog"
        aria-label="Notificações"
        tabindex="-1"
        class="fixed inset-x-4 top-18 z-40 flex max-h-[70dvh] flex-col overflow-hidden rounded-xl border-2 border-line bg-canvas shadow-2xl focus:outline-none sm:absolute sm:inset-x-auto sm:end-0 sm:top-full sm:mt-2 sm:w-96"
      >
        <div class="flex items-center justify-between gap-4 border-b border-line px-4 py-3">
          <h2 class="font-bold">Notificações</h2>
          <button
            v-if="unread"
            type="button"
            class="tap text-xs font-semibold text-accent hover:underline"
            @click="readAll"
          >
            Marcar todas como lidas
          </button>
        </div>
        <div class="min-h-0 flex-1 overflow-y-auto p-2">
          <p v-if="loading && !items.length" class="p-4 text-sm text-muted">Carregando…</p>
          <p v-else-if="error" class="p-4 text-sm text-red-600 dark:text-red-400">{{ error }}</p>
          <p v-else-if="!items.length" class="p-4 text-sm text-muted">
            Nada por aqui ainda. Curtidas, comentários e seguidores novos aparecem aqui.
          </p>
          <ul v-else class="flex flex-col">
            <NotificationItem
              v-for="group in groups"
              :key="group[0]!.id"
              :items="group"
              compact
              @open="openItem"
            />
          </ul>
        </div>
        <RouterLink
          to="/notificacoes"
          class="border-t border-line px-4 py-3 text-center text-sm font-semibold text-accent hover:bg-hover"
        >
          Ver todas
        </RouterLink>
      </div>
    </Transition>
  </div>
</template>
