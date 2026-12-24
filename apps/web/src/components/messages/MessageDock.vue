<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { messageApi } from '@/api';
import type { Conversation } from '@/api/types';
import { useMessageDock } from '@/composables/useMessageDock';
import { useMessages } from '@/composables/useMessages';
import { useSession } from '@/composables/useSession';
import { conversationPreview } from '@/lib/messages';
import AppIcon from '@/components/ui/AppIcon.vue';
import IconButton from '@/components/ui/IconButton.vue';
import UserAvatar from '@/components/ui/UserAvatar.vue';
import ConversationList from './ConversationList.vue';
import MessageThread from './MessageThread.vue';

const { user } = useSession();
const { counts, total, refresh } = useMessages();
const { visible, open } = useMessageDock();

const recent = ref<Conversation[]>([]);
const activeId = ref<number>();
const folder = ref<'inbox' | 'requests'>('inbox');
const panel = ref<HTMLElement>();
const pill = ref<HTMLButtonElement>();

/** A conversa não lida mais recente vira a prévia; sem novidade, aparecem as últimas pessoas. */
const unread = computed(() => recent.value.find((item) => item.unread_count > 0));
const people = computed(() =>
  recent.value
    .flatMap((item) => (item.other && !item.other.deleted ? [item.other] : []))
    .slice(0, 3),
);
/**
 * Fechado, o atalho é só um círculo que cabe na margem da página, sem cobrir os botões dela.
 * A prévia abre com o mouse em cima e, por alguns segundos, quando chega mensagem.
 */
const PREVIEW_TIME = 6000;
const hovered = ref(false);
const announcing = ref(false);
const expanded = computed(() => hovered.value || announcing.value);
let previewTimer: ReturnType<typeof setTimeout> | undefined;
watch(
  () => unread.value && `${unread.value.id}-${unread.value.last_message_at}`,
  (now) => {
    clearTimeout(previewTimer);
    announcing.value = !!now;
    if (now) previewTimer = setTimeout(() => (announcing.value = false), PREVIEW_TIME);
  },
);
const badge = computed(() => (total.value > 99 ? '99+' : String(total.value)));

async function loadRecent() {
  try {
    recent.value = (await messageApi.conversations('inbox', null)).data;
  } catch {
    // Sem rede: o atalho continua, só sem a prévia.
  }
}
// Com mensagem não lida, a prévia acompanha cada leitura; sem, só quando o número muda.
watch(counts, (now, before) => {
  if (now.conversations || before.conversations) void loadRecent();
});

async function show() {
  activeId.value = undefined;
  folder.value = !counts.value.conversations && counts.value.requests ? 'requests' : 'inbox';
  open.value = true;
  hovered.value = false;
  await nextTick();
  panel.value?.focus();
}

async function close() {
  open.value = false;
  void loadRecent();
  await nextTick();
  pill.value?.focus();
}

async function back() {
  activeId.value = undefined;
  await nextTick();
  panel.value?.focus();
}

onMounted(() => {
  visible.value = true;
  void loadRecent();
});
onBeforeUnmount(() => {
  clearTimeout(previewTimer);
  visible.value = false;
  open.value = false;
});
</script>

<!-- Atalho no canto, só no computador (abaixo de 1024 px, Mensagens fica no BottomNav): prévia fechado; lista e conversa rápida aberto. -->
<template>
  <div class="fixed z-40 hidden lg:block" :class="open ? 'end-6 bottom-6' : 'end-2 bottom-4'">
    <button
      v-if="!open"
      ref="pill"
      type="button"
      class="flex h-12 max-w-80 items-center rounded-full border border-line bg-canvas text-ink shadow-xl focus-ring shadow-black/15 transition-transform hover:-translate-y-0.5 motion-reduce:transition-none dark:bg-gray-900 dark:shadow-black/50"
      aria-haspopup="dialog"
      @mouseenter="hovered = true"
      @mouseleave="hovered = false"
      @click="show"
    >
      <span class="relative mx-[11px] flex shrink-0">
        <AppIcon name="chat" class="size-6 stroke-2" />
        <span
          v-if="total"
          class="absolute -end-2 -top-2 grid h-5 min-w-5 place-items-center rounded-full bg-social px-1 text-[11px] font-bold text-on-social tabular-nums"
        >
          {{ badge }}<span class="sr-only"> não lidas</span>
        </span>
      </span>
      <!-- A coluna cresce de 0 até a largura do texto: o círculo se estica sem medir nada. -->
      <span
        class="grid min-w-0 transition-[grid-template-columns,opacity] duration-300 ease-out motion-reduce:transition-none"
        :class="expanded ? 'grid-cols-[1fr]' : 'grid-cols-[0fr] opacity-0'"
      >
        <span class="min-w-0 overflow-hidden">
          <span v-if="unread" class="block ps-1 pe-5 text-start text-sm leading-tight">
            <span class="block truncate font-bold">{{ unread.other?.name }}</span>
            <span class="block truncate text-muted">
              {{ conversationPreview(unread, user?.id ?? 0) }}
            </span>
          </span>
          <span v-else class="flex w-max items-center gap-4 ps-1 pe-5">
            <span class="font-bold">Mensagens</span>
            <span v-if="people.length" class="flex -space-x-3" aria-hidden="true">
              <UserAvatar
                v-for="person in people"
                :key="person.id"
                :name="person.name"
                :src="person.avatar"
                size="sm"
              />
            </span>
          </span>
        </span>
      </span>
    </button>

    <section
      v-else
      ref="panel"
      role="dialog"
      aria-label="Mensagens"
      tabindex="-1"
      class="flex h-[min(36rem,calc(100dvh-7rem))] w-[22.5rem] animate-fade-in flex-col overflow-hidden rounded-2xl border border-line bg-canvas text-ink shadow-2xl shadow-black/20 outline-none motion-reduce:animate-none dark:shadow-black/60"
      @keydown.esc="close"
    >
      <MessageThread
        v-if="activeId"
        :key="activeId"
        :conversation-id="activeId"
        compact
        @back="back"
        @changed="refresh"
      >
        <template #actions>
          <RouterLink
            :to="{ name: 'conversation', params: { id: activeId } }"
            class="rounded-lg p-2 focus-ring transition-colors hover:bg-hover"
            aria-label="Abrir em tela inteira"
            title="Abrir em tela inteira"
          >
            <AppIcon name="expand" class="size-5" />
          </RouterLink>
          <IconButton icon="close" label="Fechar mensagens" @click="close" />
        </template>
      </MessageThread>
      <template v-else>
        <header class="flex h-14 shrink-0 items-center justify-between ps-4 pe-2">
          <h2 class="text-lg font-bold text-ink-strong">Mensagens</h2>
          <div class="flex items-center">
            <RouterLink
              :to="{ name: 'messages' }"
              class="rounded-lg p-2 focus-ring transition-colors hover:bg-hover"
              aria-label="Abrir em tela inteira"
              title="Abrir em tela inteira"
            >
              <AppIcon name="expand" class="size-5" />
            </RouterLink>
            <IconButton icon="close" label="Fechar mensagens" @click="close" />
          </div>
        </header>
        <ConversationList
          v-model:folder="folder"
          class="flex-1"
          compact
          @select="(id) => (activeId = id)"
        />
      </template>
    </section>
  </div>
</template>
