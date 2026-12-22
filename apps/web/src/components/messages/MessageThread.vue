<script setup lang="ts">
import { computed, nextTick, onBeforeUnmount, ref, useId, watch } from 'vue';
import { useRouter } from 'vue-router';
import { messageApi } from '@/api';
import type { ChatMessage, Conversation } from '@/api/types';
import { useConfirm } from '@/composables/useConfirm';
import { useMessages } from '@/composables/useMessages';
import { useRealtime, type ConversationChange } from '@/composables/useRealtime';
import { useSession } from '@/composables/useSession';
import { useToast } from '@/composables/useToast';
import { ApiError, errorMessage, NOT_FOUND, isCancelled } from '@/lib/http';
import { mergeMessages, messageError, messageRows, seenMessageId, timeOfDay } from '@/lib/messages';
import { closeNotifications } from '@/lib/push';
import AppIcon from '@/components/ui/AppIcon.vue';
import AsyncState from '@/components/ui/AsyncState.vue';
import BaseButton from '@/components/ui/BaseButton.vue';
import IconButton from '@/components/ui/IconButton.vue';
import UserAvatar from '@/components/ui/UserAvatar.vue';
import ReportDialog from '@/components/social/ReportDialog.vue';
import AttachmentCard from './AttachmentCard.vue';

const POLL_MS = 5_000;
/** Com o tempo real ligado, a consulta é só uma reserva. */
const CONNECTED_POLL_MS = 30_000;
const props = defineProps<{
  conversationId: number;
  /** No atalho do canto: cabeçalho menor e voltar sem trocar de página. */
  compact?: boolean;
}>();
const emit = defineEmits<{ changed: []; back: [] }>();
const draftId = useId();

const router = useRouter();
const toast = useToast();
const { confirm } = useConfirm();
const { user } = useSession();
const unread = useMessages();
const { connected, onConversationChange } = useRealtime();
const viewerId = computed(() => user.value?.id ?? 0);

const conversation = ref<Conversation | null>(null);
const messages = ref<ChatMessage[]>([]);
const hasOlder = ref(false);
const loading = ref(true);
const loadingOlder = ref(false);
const error = ref('');
const draft = ref('');
const sending = ref(false);
const deciding = ref(false);
const reporting = ref<ChatMessage | null>(null);
const reportPending = ref(false);
const scroller = ref<HTMLElement>();
const composer = ref<HTMLTextAreaElement>();
let controller: AbortController | undefined;
let timer: number | undefined;
let polledAt = 0;
let pollRun = 0;

const other = computed(() => conversation.value?.other ?? null);
const seenId = computed(() =>
  seenMessageId(
    messages.value,
    viewerId.value,
    conversation.value?.other_last_read_message_id ?? null,
  ),
);
const lastId = computed(() => messages.value.at(-1)?.id ?? 0);
const rows = computed(() => messageRows(messages.value));
const isMine = (message: ChatMessage) => message.sender_id === viewerId.value;

function atBottom() {
  const element = scroller.value;
  return !element || element.scrollHeight - element.scrollTop - element.clientHeight < 80;
}

async function toBottom() {
  await nextTick();
  scroller.value?.scrollTo({ top: scroller.value.scrollHeight });
}

/** Marca como lida quando há mensagem da outra pessoa e a aba está à vista. */
async function markRead() {
  const current = conversation.value;
  if (!current || document.visibilityState !== 'visible' || !lastId.value) return;
  const theirs = messages.value.some(
    (message) => message.sender_id !== viewerId.value && message.id === lastId.value,
  );
  if (!current.unread_count && !theirs) return;
  current.unread_count = 0;
  try {
    await messageApi.read(current.id, lastId.value);
    // A notificação desta conversa, se ainda estiver no aparelho, já não é novidade.
    void closeNotifications(`conversa-${current.id}`).catch(() => undefined);
    void unread.refresh();
  } catch {
    // Sem rede: a próxima atualização tenta de novo.
  }
}

async function load() {
  controller?.abort();
  const current = (controller = new AbortController());
  loading.value = true;
  error.value = '';
  conversation.value = null;
  messages.value = [];
  try {
    const [info, page] = await Promise.all([
      messageApi.show(props.conversationId, current.signal),
      messageApi.messages(props.conversationId, {}, current.signal),
    ]);
    if (current !== controller) return;
    conversation.value = info;
    messages.value = page.data;
    hasOlder.value = page.meta.has_more;
    // A lista só aparece quando o carregamento termina: rola depois disso.
    loading.value = false;
    await toBottom();
    void markRead();
  } catch (reason) {
    if (isCancelled(reason)) return;
    error.value = errorMessage(reason);
  } finally {
    if (current === controller) loading.value = false;
  }
}

/** Mensagens novas e o "Visto" da outra pessoa: com um aviso do tempo real ou pela consulta. */
async function poll() {
  if (!conversation.value || document.visibilityState !== 'visible' || loading.value) return;
  const current = controller;
  const run = ++pollRun;
  polledAt = Date.now();
  try {
    const stick = atBottom();
    const [info, page] = await Promise.all([
      messageApi.show(props.conversationId, current?.signal),
      messageApi.messages(props.conversationId, { after: lastId.value }, current?.signal),
    ]);
    if (current !== controller) return;
    // Uma resposta atrasada não desfaz o que uma consulta mais nova já mostrou.
    if (run === pollRun) conversation.value = info;
    if (page.data.length) {
      messages.value = mergeMessages(messages.value, page.data);
      if (stick) await toBottom();
    }
    void markRead();
  } catch (reason) {
    if (reason instanceof ApiError && reason.status === 404) {
      error.value = NOT_FOUND;
      conversation.value = null;
    }
  }
}

async function loadOlder() {
  const first = messages.value[0];
  if (!first || loadingOlder.value) return;
  loadingOlder.value = true;
  const element = scroller.value;
  const before = element ? element.scrollHeight - element.scrollTop : 0;
  try {
    const page = await messageApi.messages(props.conversationId, { before: first.id });
    messages.value = mergeMessages(messages.value, page.data);
    hasOlder.value = page.meta.has_more;
    await nextTick();
    // Mantém na tela a mesma mensagem que estava antes de carregar as antigas.
    if (element) element.scrollTop = element.scrollHeight - before;
  } catch (reason) {
    toast.error(errorMessage(reason));
  } finally {
    loadingOlder.value = false;
  }
}

/** Relê se ainda dá para enviar, sem travar o campo: a próxima mensagem não espera por isto. */
async function refreshInfo() {
  const current = controller;
  const run = ++pollRun;
  try {
    const info = await messageApi.show(props.conversationId, current?.signal);
    if (current === controller && run === pollRun) conversation.value = info;
  } catch {
    // Sem rede: a próxima consulta atualiza.
  }
}

async function send() {
  const body = draft.value.trim();
  if (!body || sending.value || !conversation.value) return;
  sending.value = true;
  try {
    const message = await messageApi.send(conversation.value.id, { body });
    draft.value = '';
    messages.value = mergeMessages(messages.value, [message]);
    await toBottom();
    emit('changed');
    void refreshInfo();
  } catch (reason) {
    toast.error(messageError(reason));
  } finally {
    sending.value = false;
    composer.value?.focus();
  }
}

function onKeydown(event: KeyboardEvent) {
  // Enter envia; Shift+Enter quebra a linha.
  if (event.key === 'Enter' && !event.shiftKey && !event.isComposing) {
    event.preventDefault();
    void send();
  }
}

async function remove(message: ChatMessage) {
  const ok = await confirm({
    title: 'Apagar mensagem?',
    message: 'Ela some para as duas pessoas e fica “Mensagem apagada”.',
    action: 'Apagar',
    danger: true,
  });
  if (!ok) return;
  try {
    const updated = await messageApi.remove(message.id);
    messages.value = mergeMessages(messages.value, [updated]);
    emit('changed');
  } catch (reason) {
    toast.error(errorMessage(reason));
  }
}

async function submitReport(reason: string) {
  const message = reporting.value;
  if (!message || !reason) return;
  reportPending.value = true;
  try {
    await messageApi.report(message.id, reason);
    reporting.value = null;
    toast.success('Denúncia enviada. A moderação vê só esta mensagem e as anteriores.');
  } catch (reason) {
    toast.error(messageError(reason));
  } finally {
    reportPending.value = false;
  }
}

async function decide(accept: boolean) {
  const current = conversation.value;
  if (!current) return;
  deciding.value = true;
  try {
    if (accept) {
      conversation.value = await messageApi.accept(current.id);
      toast.success('Conversa aceita.');
      // Agora ela fica em "Conversas".
      if (!props.compact)
        await router.replace({ name: 'conversation', params: { id: current.id } });
    } else {
      await messageApi.decline(current.id);
      toast.info('Solicitação recusada. A pessoa não é avisada.');
      if (props.compact) emit('back');
      else await router.replace({ name: 'messages', query: { pasta: 'solicitacoes' } });
    }
    void unread.refresh();
    emit('changed');
  } catch (reason) {
    toast.error(messageError(reason));
  } finally {
    deciding.value = false;
  }
}

function onChange(change: ConversationChange) {
  const current = conversation.value;
  if (!current || change.conversation_id !== current.id) return;
  if (change.kind === 'read' && change.message_id) {
    if (change.actor_id === viewerId.value) return;
    current.other_last_read_message_id = Math.max(
      current.other_last_read_message_id ?? 0,
      change.message_id,
    );
  } else if (change.kind === 'deleted' || change.kind === 'hidden') {
    const status = change.kind;
    messages.value = messages.value.map((message) =>
      message.id === change.message_id
        ? { ...message, status, body: null, attachment: null }
        : message,
    );
  } else void poll();
}

function onVisible() {
  if (document.visibilityState === 'visible') void poll();
}

watch(() => props.conversationId, load, { immediate: true });
timer = window.setInterval(() => {
  if (!connected.value || Date.now() - polledAt >= CONNECTED_POLL_MS) void poll();
}, POLL_MS);
const stopListening = onConversationChange(onChange);
// Ao conectar (ou voltar), busca o que chegou enquanto ninguém avisava.
watch(connected, (on) => on && void poll());
document.addEventListener('visibilitychange', onVisible);
onBeforeUnmount(() => {
  controller?.abort();
  stopListening();
  window.clearInterval(timer);
  document.removeEventListener('visibilitychange', onVisible);
});
</script>

<template>
  <div class="flex h-full min-h-0 flex-col">
    <!-- Fora do carregamento: dá para voltar mesmo se a conversa falhar. -->
    <header
      class="flex shrink-0 items-center gap-2 border-b border-line"
      :class="compact ? 'h-14 px-2' : 'h-[4.75rem] px-4 lg:px-6'"
    >
      <IconButton
        v-if="compact"
        icon="chevronLeft"
        label="Voltar para as conversas"
        @click="emit('back')"
      />
      <RouterLink
        v-else
        :to="{ name: 'messages', query: $route.query }"
        class="-ms-2 rounded-lg p-2 focus-ring transition-colors hover:bg-hover lg:hidden"
        aria-label="Voltar para as conversas"
        title="Voltar para as conversas"
      >
        <AppIcon name="chevronLeft" />
      </RouterLink>
      <!-- Conta excluída: só o rótulo, sem perfil para abrir. -->
      <span v-if="other?.deleted" class="flex min-w-0 items-center gap-3">
        <UserAvatar name="?" :src="null" :size="compact ? 'sm' : 'md'" />
        <span class="block truncate font-bold text-muted">{{ other.name }}</span>
      </span>
      <RouterLink
        v-else-if="other"
        :to="{ name: 'profile', params: { id: other.id } }"
        class="flex min-w-0 items-center gap-3 rounded-3xl focus-ring"
      >
        <UserAvatar :name="other.name" :src="other.avatar" :size="compact ? 'sm' : 'md'" />
        <span class="min-w-0 leading-tight">
          <span class="block truncate font-bold text-ink-strong">{{ other.name }}</span>
          <span v-if="other.username" class="block truncate text-sm text-muted">
            @{{ other.username }}
          </span>
        </span>
      </RouterLink>
      <div class="ms-auto flex shrink-0 items-center">
        <slot name="actions" />
      </div>
    </header>

    <div v-if="error" class="p-4">
      <AsyncState
        :error="error"
        not-found-text="Esta conversa não existe mais ou não é sua."
        @retry="load"
      />
    </div>
    <AsyncState v-else :loading="loading">
      <template #loading>
        <div class="flex flex-col gap-4 p-6" aria-hidden="true">
          <div
            v-for="n in 5"
            :key="n"
            class="h-10 w-1/2 animate-pulse rounded-3xl bg-hover"
            :class="{ 'self-end': n % 2 === 0 }"
          />
        </div>
      </template>
      <template v-if="conversation">
        <div
          ref="scroller"
          class="flex min-h-0 flex-1 flex-col overflow-x-hidden overflow-y-auto overscroll-contain py-4"
          :class="compact ? 'px-3' : 'px-4 lg:px-6'"
          aria-live="polite"
          aria-relevant="additions"
        >
          <div v-if="hasOlder" class="flex justify-center pb-2">
            <BaseButton variant="ghost" size="sm" :loading="loadingOlder" @click="loadOlder">
              Carregar anteriores
            </BaseButton>
          </div>
          <!-- Começo da conversa: com quem é. -->
          <div
            v-else-if="other && !other.deleted && !compact"
            class="flex flex-col items-center gap-3 px-4 pt-8 pb-10 text-center"
          >
            <UserAvatar :name="other.name" :src="other.avatar" size="card" />
            <div>
              <p class="text-xl font-bold text-ink-strong">{{ other.name }}</p>
              <p v-if="other.username" class="text-sm text-muted">@{{ other.username }}</p>
            </div>
            <BaseButton
              size="sm"
              variant="outline"
              :to="{ name: 'profile', params: { id: other.id } }"
            >
              Ver perfil
            </BaseButton>
          </div>
          <p v-if="!messages.length" class="m-auto text-sm text-muted">
            Nenhuma mensagem ainda. Diga oi!
          </p>
          <!-- Poucas mensagens ficam embaixo, perto do campo de texto. -->
          <div v-else class="mt-auto" aria-hidden="true" />
          <template v-for="{ message, day, first, last } in rows" :key="message.id">
            <p v-if="day" class="py-4 text-center text-xs font-semibold text-muted">{{ day }}</p>
            <div
              class="group flex shrink-0 items-end gap-2"
              :class="[
                isMine(message) ? 'self-end' : 'self-start',
                compact ? 'max-w-[90%]' : 'max-w-[85%] lg:max-w-[65%]',
                first && !day ? 'mt-3' : 'mt-0.5',
              ]"
            >
              <!-- A foto marca o fim da sequência; o espaço alinha as outras. -->
              <div v-if="!isMine(message)" class="w-9 shrink-0">
                <UserAvatar v-if="last && other" :name="other.name" :src="other.avatar" size="sm" />
              </div>
              <div
                class="flex min-w-0 flex-col gap-1"
                :class="isMine(message) ? 'items-end' : 'items-start'"
              >
                <div
                  class="flex max-w-full items-center gap-1"
                  :class="{ 'flex-row-reverse': !isMine(message) }"
                >
                  <!-- Com mouse, aparece ao passar; no toque, fica discreto e sempre visível. -->
                  <IconButton
                    v-if="message.status === 'sent'"
                    :icon="isMine(message) ? 'trash' : 'flag'"
                    :label="isMine(message) ? 'Apagar mensagem' : 'Denunciar mensagem'"
                    class="shrink-0 opacity-0 transition-opacity group-hover:opacity-100 focus-visible:opacity-100 pointer-coarse:opacity-50"
                    @click="isMine(message) ? remove(message) : (reporting = message)"
                  />
                  <div
                    class="flex min-w-0 flex-col gap-1"
                    :class="isMine(message) ? 'items-end' : 'items-start'"
                  >
                    <p
                      v-if="message.status !== 'sent'"
                      class="rounded-3xl border border-line px-4 py-2 text-sm text-muted italic"
                    >
                      {{
                        message.status === 'deleted'
                          ? 'Mensagem apagada'
                          : 'Mensagem removida pela moderação'
                      }}
                    </p>
                    <p
                      v-else-if="message.body"
                      class="max-w-full rounded-3xl px-4 py-2 wrap-anywhere whitespace-pre-line"
                      :class="[
                        isMine(message)
                          ? [
                              'bg-social text-on-social',
                              !first && 'rounded-tr-md',
                              !last && 'rounded-br-md',
                            ]
                          : [
                              'bg-gray-100 text-ink dark:bg-gray-800',
                              !first && 'rounded-tl-md',
                              !last && 'rounded-bl-md',
                            ],
                        { 'text-sm': compact },
                      ]"
                    >
                      {{ message.body }}
                    </p>
                    <AttachmentCard v-if="message.attachment" :attachment="message.attachment" />
                  </div>
                </div>
                <span v-if="last || message.id === seenId" class="px-2 text-xs text-muted">
                  {{ timeOfDay(message.created_at) }}
                  <template v-if="message.id === seenId"> · Visto</template>
                </span>
              </div>
            </div>
          </template>
        </div>

        <div class="shrink-0" :class="compact ? 'p-3' : 'p-4 lg:px-6'">
          <div
            v-if="conversation.state === 'request'"
            class="mb-3 flex flex-col items-center gap-3 border-t border-line pt-4 text-center text-sm"
          >
            <p>
              <strong>{{ other?.name }}</strong> quer conversar com você. Você ainda não segue essa
              pessoa. Responder também aceita.
            </p>
            <div class="flex gap-2">
              <BaseButton size="sm" :loading="deciding" @click="decide(true)">Aceitar</BaseButton>
              <BaseButton size="sm" variant="outline" :disabled="deciding" @click="decide(false)">
                Recusar
              </BaseButton>
            </div>
          </div>
          <p v-if="conversation.blocked" class="py-2 text-center text-sm text-muted">
            Você bloqueou esta pessoa. Desbloqueie no perfil dela para voltar a conversar.
          </p>
          <p v-else-if="!conversation.can_send" class="py-2 text-center text-sm text-muted">
            {{ conversation.send_blocker ?? 'Não é possível enviar mensagens nesta conversa.' }}
          </p>
          <form
            v-else
            class="flex items-end gap-1 rounded-3xl border-2 border-line bg-canvas py-1 ps-5 pe-2 transition-colors focus-within:border-brand-strong"
            @submit.prevent="send"
          >
            <label class="sr-only" :for="draftId">Mensagem para {{ other?.name }}</label>
            <textarea
              :id="draftId"
              ref="composer"
              v-model="draft"
              rows="1"
              maxlength="2000"
              placeholder="Mensagem…"
              class="field-sizing-content max-h-40 min-h-10 min-w-0 flex-1 resize-none bg-transparent py-2 outline-none"
              @keydown="onKeydown"
            />
            <button
              v-if="draft.trim() || sending"
              type="submit"
              class="h-10 shrink-0 rounded-full px-3 text-sm font-bold text-accent focus-ring hover:bg-hover disabled:opacity-60"
              :disabled="sending"
            >
              {{ sending ? 'Enviando…' : 'Enviar' }}
            </button>
          </form>
        </div>
      </template>
    </AsyncState>

    <ReportDialog
      :open="reporting !== null"
      title="Denunciar mensagem"
      :pending="reportPending"
      @close="reporting = null"
      @submit="submitReport"
    />
  </div>
</template>
