<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { reviewApi } from '@/api';
import type { PersonSummary, ReviewComment, ReviewKind } from '@/api/types';
import { useConfirm } from '@/composables/useConfirm';
import { useSession } from '@/composables/useSession';
import { useToast } from '@/composables/useToast';
import { timeAgo } from '@/lib/format';
import { errorMessage } from '@/lib/http';
import { splitMentions, toStored } from '@/lib/mentions';
import BaseButton from '@/components/ui/BaseButton.vue';
import UserAvatar from '@/components/ui/UserAvatar.vue';
import SpoilerGuard from '@/components/ui/SpoilerGuard.vue';
import MentionTextarea from './MentionTextarea.vue';
import ReportDialog from './ReportDialog.vue';

const props = defineProps<{ kind: ReviewKind; reviewId: number }>();
/** Variação do total de comentários (+1 ao comentar, −1 ao excluir). */
const emit = defineEmits<{ count: [delta: number]; close: [] }>();

const { user, isVerified } = useSession();
const toast = useToast();

// Comentários em ordem de chegada; respostas (um nível) ficam sob o comentário original.
const comments = ref<ReviewComment[]>([]);
const page = ref(0);
const lastPage = ref(1);
const loading = ref(false);
const error = ref('');
async function loadMore() {
  loading.value = true;
  error.value = '';
  try {
    const result = await reviewApi.comments(props.kind, props.reviewId, page.value + 1);
    comments.value = [...comments.value, ...result.data];
    page.value = result.meta.current_page;
    lastPage.value = result.meta.last_page;
  } catch (reason) {
    error.value = errorMessage(reason);
  } finally {
    loading.value = false;
  }
}
onMounted(loadMore);

const threads = computed(() => {
  const replies = new Map<number, ReviewComment[]>();
  for (const comment of comments.value)
    if (comment.parent_id)
      replies.set(comment.parent_id, [...(replies.get(comment.parent_id) ?? []), comment]);
  return comments.value
    .filter((comment) => !comment.parent_id)
    .map((comment) => ({ comment, replies: replies.get(comment.id) ?? [] }));
});

// Novo comentário ou resposta.
const body = ref('');
const picked = ref<PersonSummary[]>([]);
const spoiler = ref(false);
const replyTo = ref<ReviewComment>();
const sending = ref(false);
async function send() {
  const text = body.value.trim();
  if (!text) return;
  sending.value = true;
  try {
    const created = await reviewApi.comment(props.kind, props.reviewId, {
      body: toStored(text, picked.value),
      parent_id: replyTo.value?.id ?? null,
      contains_spoilers: spoiler.value,
    });
    comments.value = [...comments.value, created];
    body.value = '';
    picked.value = [];
    spoiler.value = false;
    replyTo.value = undefined;
    emit('count', 1);
  } catch (reason) {
    toast.error(errorMessage(reason));
  } finally {
    sending.value = false;
  }
}
// Cancelar fecha a caixa de comentários; com texto escrito, pergunta antes de descartar.
const { confirm } = useConfirm();
async function cancel() {
  if (body.value.trim()) {
    const ok = await confirm({
      title: 'Descartar o comentário?',
      message: 'O que você escreveu não será enviado.',
      action: 'Descartar',
      danger: true,
    });
    if (!ok) return;
  }
  body.value = '';
  picked.value = [];
  spoiler.value = false;
  replyTo.value = undefined;
  emit('close');
}
// Responder já marca quem escreveu o comentário (menos a si mesmo).
function reply(comment: ReviewComment) {
  replyTo.value = comment;
  const person = comment.user;
  if (person.id !== user.value?.id && !body.value.includes(`@${person.name}`)) {
    body.value = `@${person.name} ${body.value}`;
    if (!picked.value.some((item) => item.id === person.id))
      picked.value = [...picked.value, person];
  }
  document.getElementById(`comment-form-${props.reviewId}`)?.focus();
}

async function remove(comment: ReviewComment) {
  const before = comments.value;
  const removed = before.filter((item) => item.id === comment.id || item.parent_id === comment.id);
  comments.value = before.filter((item) => !removed.includes(item));
  try {
    await reviewApi.deleteComment(comment.id);
    emit('count', -removed.length);
  } catch (reason) {
    comments.value = before;
    toast.error(errorMessage(reason));
  }
}

const reporting = ref<ReviewComment>();
const reportPending = ref(false);
async function report(reason: string) {
  if (!reporting.value || !reason) return;
  reportPending.value = true;
  try {
    await reviewApi.reportComment(reporting.value.id, reason);
    toast.success('Denúncia enviada. Obrigado por avisar.');
    reporting.value = undefined;
  } catch (reason) {
    toast.error(errorMessage(reason));
  } finally {
    reportPending.value = false;
  }
}
</script>

<template>
  <div class="flex flex-col gap-4">
    <p v-if="error" class="text-sm text-red-600 dark:text-red-400">
      {{ error }}
      <button type="button" class="font-semibold underline" @click="loadMore">
        Tentar de novo
      </button>
    </p>
    <p v-else-if="!loading && !threads.length" class="text-sm text-muted">
      Ninguém comentou ainda. Comece a conversa.
    </p>

    <ul v-if="threads.length" class="flex flex-col gap-4">
      <li v-for="thread in threads" :key="thread.comment.id" class="flex flex-col gap-3">
        <template v-for="item in [thread.comment, ...thread.replies]" :key="item.id">
          <article class="flex gap-3" :class="{ 'ms-11': item.parent_id }">
            <RouterLink
              :to="{ name: 'profile', params: { id: item.user.id } }"
              class="h-fit rounded-3xl focus-ring"
              tabindex="-1"
            >
              <UserAvatar :name="item.user.name" :src="item.user.avatar" size="sm" />
            </RouterLink>
            <div class="min-w-0 flex-1">
              <p class="text-sm">
                <RouterLink
                  :to="{ name: 'profile', params: { id: item.user.id } }"
                  class="font-bold hover:underline"
                >
                  {{ item.user.name }}
                </RouterLink>
                <span class="text-muted before:mx-1.5 before:content-['·']">
                  {{ timeAgo(item.created_at) }}
                </span>
              </p>
              <div class="mt-1 flex flex-col">
                <SpoilerGuard :spoiler="item.contains_spoilers" :owner-id="item.user.id">
                  <p class="text-sm leading-relaxed whitespace-pre-line">
                    <template
                      v-for="(piece, index) in splitMentions(item.body, item.mentions)"
                      :key="index"
                    >
                      <RouterLink
                        v-if="piece.type === 'person'"
                        :to="{ name: 'profile', params: { id: piece.person.id } }"
                        class="font-semibold text-accent hover:underline"
                        >@{{ piece.person.name }}</RouterLink
                      >
                      <span v-else-if="piece.type === 'unknown'" class="text-muted">@alguém</span>
                      <template v-else>{{ piece.text }}</template>
                    </template>
                  </p>
                </SpoilerGuard>
              </div>
              <div class="mt-1 flex gap-3 text-xs text-muted">
                <button
                  v-if="!item.parent_id && isVerified"
                  type="button"
                  class="hover:text-ink"
                  @click="reply(item)"
                >
                  Responder
                </button>
                <button
                  v-if="item.user.id === user?.id"
                  type="button"
                  class="hover:text-red-600"
                  @click="remove(item)"
                >
                  Excluir
                </button>
                <button v-else type="button" class="hover:text-ink" @click="reporting = item">
                  Denunciar
                </button>
              </div>
            </div>
          </article>
        </template>
      </li>
    </ul>

    <BaseButton
      v-if="page < lastPage"
      variant="ghost"
      size="sm"
      class="self-start"
      :loading="loading"
      @click="loadMore"
    >
      Ver mais comentários
    </BaseButton>

    <form v-if="isVerified" class="flex flex-col gap-2" @submit.prevent="send">
      <p v-if="replyTo" class="flex items-center gap-2 text-xs text-muted">
        Respondendo a <strong class="text-ink">{{ replyTo.user.name }}</strong>
        <button type="button" class="underline" @click="replyTo = undefined">cancelar</button>
      </p>
      <label :for="`comment-form-${reviewId}`" class="sr-only">Seu comentário</label>
      <MentionTextarea
        :id="`comment-form-${reviewId}`"
        v-model="body"
        v-model:picked="picked"
        :kind="kind"
        :review-id="reviewId"
        :placeholder="
          replyTo ? 'Escreva sua resposta…' : 'Escreva um comentário… Use @ para marcar alguém.'
        "
        @submit="send"
      />
      <div class="flex items-center justify-between gap-4">
        <label class="flex items-center gap-2 text-xs text-muted">
          <input v-model="spoiler" type="checkbox" class="accent-brand-600" />
          Contém spoiler
        </label>
        <div class="flex items-center gap-2">
          <BaseButton size="sm" variant="ghost" :disabled="sending" @click="cancel">
            Cancelar
          </BaseButton>
          <BaseButton type="submit" size="sm" :loading="sending" :disabled="!body.trim()">
            {{ replyTo ? 'Responder' : 'Comentar' }}
          </BaseButton>
        </div>
      </div>
    </form>
    <p v-else class="text-xs text-muted">Confirme seu e-mail para comentar.</p>

    <ReportDialog
      :open="!!reporting"
      title="Comentário"
      :pending="reportPending"
      @close="reporting = undefined"
      @submit="report"
    />
  </div>
</template>
