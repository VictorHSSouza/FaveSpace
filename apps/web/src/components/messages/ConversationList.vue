<script setup lang="ts">
import { computed, onBeforeUnmount, ref, watch } from 'vue';
import { RouterLink } from 'vue-router';
import { messageApi } from '@/api';
import type { Conversation } from '@/api/types';
import { useMessages } from '@/composables/useMessages';
import { useSession } from '@/composables/useSession';
import { errorMessage, isCancelled } from '@/lib/http';
import { timeAgo } from '@/lib/format';
import { conversationPreview } from '@/lib/messages';
import AppTabs from '@/components/ui/AppTabs.vue';
import AsyncState from '@/components/ui/AsyncState.vue';
import BaseButton from '@/components/ui/BaseButton.vue';
import UserAvatar from '@/components/ui/UserAvatar.vue';

type Folder = 'inbox' | 'requests';
const props = defineProps<{
  activeId?: number;
  folder: Folder;
  /** No atalho do canto: a linha abre a conversa ali mesmo, sem trocar de página. */
  compact?: boolean;
}>();
const emit = defineEmits<{ 'update:folder': [Folder]; select: [id: number] }>();

const { user } = useSession();
const { counts } = useMessages();
const tabs = computed(() => [
  { value: 'inbox' as const, label: 'Conversas' },
  {
    value: 'requests' as const,
    label: counts.value.requests ? `Solicitações (${counts.value.requests})` : 'Solicitações',
  },
]);
const folder = computed<Folder>({
  get: () => props.folder,
  set: (value) => emit('update:folder', value),
});

const items = ref<Conversation[]>([]);
const cursor = ref<string | null>(null);
const loading = ref(false);
const loaded = ref(false);
const error = ref('');
let controller: AbortController | undefined;

async function load(reset: boolean) {
  if (!reset && (loading.value || !cursor.value)) return;
  controller?.abort();
  const current = (controller = new AbortController());
  loading.value = true;
  error.value = '';
  try {
    const page = await messageApi.conversations(
      folder.value,
      reset ? null : cursor.value,
      current.signal,
    );
    if (current !== controller) return;
    const known = new Set(page.data.map((item) => item.id));
    items.value = reset
      ? page.data
      : [...items.value.filter((item) => !known.has(item.id)), ...page.data];
    cursor.value = page.meta.next_cursor;
    loaded.value = true;
  } catch (reason) {
    if (!isCancelled(reason)) error.value = errorMessage(reason);
  } finally {
    if (current === controller) loading.value = false;
  }
}

watch(
  folder,
  () => {
    items.value = [];
    loaded.value = false;
    void load(true);
  },
  { immediate: true },
);
// Mensagens novas mudam a ordem e a prévia: a lista acompanha cada leitura do contador.
watch(counts, async () => {
  if (!loaded.value || loading.value) return;
  const from = folder.value;
  try {
    const page = await messageApi.conversations(from, null);
    if (from !== folder.value || loading.value) return;
    // Só a primeira página muda; as mais antigas, já carregadas, continuam embaixo.
    const fresh = new Set(page.data.map((item) => item.id));
    items.value = [...page.data, ...items.value.filter((item) => !fresh.has(item.id))];
  } catch {
    // Sem rede: mantém a lista; o próximo ciclo tenta de novo.
  }
});
onBeforeUnmount(() => controller?.abort());

defineExpose({ reload: () => load(true) });

const conversationRoute = (id: number) => ({
  name: 'conversation',
  params: { id },
  query: folder.value === 'requests' ? { pasta: 'solicitacoes' } : {},
});

const emptyText = computed(() =>
  folder.value === 'requests'
    ? 'Nenhuma solicitação. Quem você não segue e quiser conversar aparece aqui primeiro.'
    : 'Nenhuma conversa ainda. Abra o perfil de alguém e toque em “Mensagem” para começar.',
);
</script>

<template>
  <div class="flex min-h-0 flex-col">
    <AppTabs v-model="folder" :tabs="tabs" :class="compact ? 'px-4' : 'px-6'" />
    <div
      :id="`panel-${folder}`"
      role="tabpanel"
      :aria-labelledby="`tab-${folder}`"
      class="min-h-0 flex-1 overflow-y-auto py-2"
    >
      <div v-if="error && !items.length" class="p-4">
        <AsyncState :error="error" @retry="load(true)" />
      </div>
      <AsyncState v-else :loading="loading && !loaded">
        <template #loading>
          <div class="flex flex-col" aria-hidden="true">
            <div v-for="n in 6" :key="n" class="flex items-center gap-3 px-6 py-3">
              <div class="size-12 shrink-0 animate-pulse rounded-3xl bg-hover" />
              <div class="flex flex-1 flex-col gap-2">
                <div class="h-3 w-1/2 animate-pulse rounded bg-hover" />
                <div class="h-3 w-3/4 animate-pulse rounded bg-hover" />
              </div>
            </div>
          </div>
        </template>
        <p v-if="!items.length" class="px-6 py-10 text-center text-sm text-muted">
          {{ emptyText }}
        </p>
        <ul v-else class="flex flex-col">
          <li v-for="item in items" :key="item.id">
            <component
              :is="compact ? 'button' : RouterLink"
              v-bind="compact ? { type: 'button' } : { to: conversationRoute(item.id) }"
              :aria-current="item.id === activeId ? 'page' : undefined"
              class="flex w-full items-center gap-3 py-3 text-start focus-ring transition-colors hover:bg-hover aria-[current=page]:bg-surface-2"
              :class="compact ? 'px-4' : 'px-6'"
              @click="compact && emit('select', item.id)"
            >
              <UserAvatar :name="item.other?.name ?? '?'" :src="item.other?.avatar" />
              <span class="min-w-0 flex-1">
                <span
                  class="block truncate"
                  :class="item.unread_count ? 'font-bold text-ink-strong' : 'font-medium'"
                >
                  {{ item.other?.name ?? 'Conta indisponível' }}
                </span>
                <span
                  class="flex gap-1 text-sm"
                  :class="item.unread_count ? 'font-semibold text-ink' : 'text-muted'"
                >
                  <span class="truncate">{{ conversationPreview(item, user?.id ?? 0) }}</span>
                  <span class="shrink-0 font-normal text-muted">
                    · {{ timeAgo(item.last_message_at) }}
                  </span>
                </span>
              </span>
              <span
                v-if="item.unread_count"
                class="grid h-5 min-w-5 shrink-0 place-items-center rounded-full bg-social px-1.5 text-[11px] font-bold text-on-social tabular-nums"
              >
                {{ item.unread_count }}<span class="sr-only"> não lidas</span>
              </span>
            </component>
          </li>
        </ul>
        <div v-if="cursor" class="flex justify-center py-3">
          <BaseButton variant="ghost" size="sm" :loading="loading" @click="load(false)">
            Carregar mais
          </BaseButton>
        </div>
      </AsyncState>
    </div>
  </div>
</template>
