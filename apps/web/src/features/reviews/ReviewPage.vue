<script setup lang="ts">
import { ref, computed } from 'vue';
import { useRoute } from 'vue-router';
import { useQuery } from '@tanstack/vue-query';
import { Heart, Bookmark, Share2, Flag, MessageCircle } from 'lucide-vue-next';
import { currentUser } from '../auth/session';
import { resource, page, send, message } from '../../lib/http';
import { queryClient } from '../../lib/query';
import { notify } from '../../lib/feedback';
import { date } from '../../lib/format';
import type { Review, Comment } from '../../types/api';
import AsyncState from '../../components/ui/AsyncState.vue';
import PaginationBar from '../../components/ui/PaginationBar.vue';
import AvatarImage from '../../components/ui/AvatarImage.vue';
import ConfirmDialog from '../../components/ui/ConfirmDialog.vue';
const route = useRoute(),
  base = `/reviews/${route.params.kind}/${route.params.id}`;
const review = useQuery({
  queryKey: ['review', base],
  queryFn: ({ signal }) => resource<Review>(base, signal),
});
const number = ref(1);
const comments = useQuery({
  queryKey: ['comments', base, number],
  queryFn: ({ signal }) => page<Comment>(`${base}/comments`, { page: number.value }, signal),
  enabled: computed(() => !!review.data.value),
});
const body = ref(''),
  spoilers = ref(false),
  replying = ref<Comment>(),
  editing = ref<Comment>(),
  busy = ref(false);
const reportTarget = ref<string>(),
  reason = ref(''),
  removing = ref<Comment>();
async function action(
  method: 'post' | 'patch' | 'delete',
  path: string,
  data?: unknown,
  text = 'Tudo certo.',
) {
  busy.value = true;
  try {
    await send(method, path, data);
    await queryClient.invalidateQueries({
      predicate: (q) =>
        ['review', 'comments', 'list-history', 'favorites', 'franchise-reviews'].includes(
          String(q.queryKey[0]),
        ),
    });
    notify(text);
    return true;
  } catch (error) {
    notify(message(error), true);
    return false;
  } finally {
    busy.value = false;
  }
}
async function submit() {
  if (!body.value.trim()) return;
  const ok = await action(
    editing.value ? 'patch' : 'post',
    editing.value ? `/comments/${editing.value.id}` : `${base}/comments`,
    { body: body.value, parent_id: replying.value?.id, contains_spoilers: spoilers.value },
    editing.value ? 'Comentário atualizado.' : 'Sua opinião entrou na conversa.',
  );
  if (ok) {
    body.value = '';
    spoilers.value = false;
    replying.value = undefined;
    editing.value = undefined;
  }
}
async function report() {
  if (!reason.value.trim()) {
    notify('Conte o motivo da denúncia.', true);
    return;
  }
  if (
    await action(
      'post',
      reportTarget.value!,
      { reason: reason.value },
      'Denúncia enviada à moderação.',
    )
  ) {
    reportTarget.value = undefined;
    reason.value = '';
  }
}
function reply(comment: Comment) {
  replying.value = comment;
  editing.value = undefined;
  body.value = '';
  document.getElementById('comment-body')?.focus();
}
function edit(comment: Comment) {
  editing.value = comment;
  replying.value = undefined;
  body.value = comment.body;
  spoilers.value = comment.contains_spoilers;
  document.getElementById('comment-body')?.focus();
}
async function remove() {
  if (await action('delete', `/comments/${removing.value?.id}`, undefined, 'Comentário excluído.'))
    removing.value = undefined;
}
</script>
<template>
  <RouterLink class="back-link" to="/inicio">← Meu universo</RouterLink
  ><AsyncState
    :loading="review.isPending.value"
    :error="review.error.value"
    @retry="review.refetch()"
    ><template v-if="review.data.value"
      ><article class="panel review-full">
        <span class="eyebrow">UMA OPINIÃO, MUITAS CONEXÕES</span>
        <div v-if="review.data.value.user" class="feed-author">
          <RouterLink :to="`/perfil/${review.data.value.user.id}`"
            ><AvatarImage :name="review.data.value.user.name"
          /></RouterLink>
          <div>
            <RouterLink :to="`/perfil/${review.data.value.user.id}`"
              ><strong>{{ review.data.value.user.name }}</strong></RouterLink
            >
            <p>
              {{ date(review.data.value.created_at) }} ·
              {{ review.data.value.is_public ? 'Review pública' : 'Review privada' }}
            </p>
          </div>
        </div>
        <h1 class="sr-only">Review e discussão</h1>
        <p class="review-body prose">{{ review.data.value.review }}</p>
        <div class="review-interactions">
          <button
            :disabled="busy"
            :aria-pressed="!!review.data.value.viewer_liked"
            @click="action(review.data.value.viewer_liked ? 'delete' : 'post', `${base}/like`)"
          >
            <Heart :size="18" />{{ review.data.value.likes_count }} curtidas</button
          ><span
            ><MessageCircle :size="18" />{{ review.data.value.comments_count }} comentários</span
          ><button
            :disabled="busy"
            :aria-pressed="!!review.data.value.viewer_favorited"
            @click="
              action(
                review.data.value.viewer_favorited ? 'delete' : 'post',
                `${base}/favorite`,
                undefined,
                'Seus textos salvos foram atualizados.',
              )
            "
          >
            <Bookmark :size="18" />{{
              review.data.value.viewer_favorited ? 'Salva' : 'Salvar'
            }}</button
          ><button
            v-if="review.data.value.is_public"
            :disabled="busy"
            :aria-pressed="!!review.data.value.viewer_shared"
            @click="
              action(
                review.data.value.viewer_shared ? 'delete' : 'post',
                `${base}/share`,
                undefined,
                'Compartilhamento atualizado.',
              )
            "
          >
            <Share2 :size="18" />{{ review.data.value.shares_count }} compartilhamentos</button
          ><button aria-label="Denunciar review" @click="reportTarget = `${base}/reports`">
            <Flag :size="17" />
          </button>
        </div>
      </article>
      <section class="reading-section">
        <div class="section-heading"><h2>A conversa continua</h2></div>
        <form class="panel padded form-stack" @submit.prevent="submit">
          <p v-if="replying || editing" class="muted">
            {{ editing ? 'Editando seu comentário' : `Respondendo a ${replying?.user.name}` }}
            <button
              type="button"
              class="text-link"
              @click="
                replying = undefined;
                editing = undefined;
                body = '';
              "
            >
              Cancelar
            </button>
          </p>
          <label for="comment-body"
            >Sua opinião<textarea
              id="comment-body"
              v-model="body"
              rows="3"
              maxlength="2000"
              required
              placeholder="Uma boa conversa começa com uma opinião…"
            />
          </label>
          <div class="actions spread">
            <label class="check"><input v-model="spoilers" type="checkbox" />Contém spoilers</label
            ><button class="button" :disabled="busy || !body.trim()">
              {{ busy ? 'Enviando…' : editing ? 'Salvar comentário' : 'Publicar comentário' }}
            </button>
          </div>
        </form>
        <AsyncState
          :loading="comments.isPending.value"
          :error="comments.error.value"
          :empty="!comments.data.value?.data.length"
          title="Vamos começar a conversa?"
          description="Compartilhe o que você achou desta review."
          @retry="comments.refetch()"
          ><article
            v-for="comment in comments.data.value?.data"
            :id="`comment-${comment.id}`"
            :key="comment.id"
            :class="['panel comment-card', { reply: comment.parent_id }]"
          >
            <div class="feed-author">
              <RouterLink :to="`/perfil/${comment.user.id}`"
                ><AvatarImage :name="comment.user.name" /></RouterLink
              ><RouterLink :to="`/perfil/${comment.user.id}`"
                ><strong>{{ comment.user.name }}</strong></RouterLink
              ><span class="muted">{{ date(comment.created_at) }}</span>
            </div>
            <p v-if="comment.parent_id" class="small muted">
              Resposta ao comentário #{{ comment.parent_id }}
            </p>
            <details v-if="comment.contains_spoilers" class="spoiler">
              <summary>Este comentário contém spoilers. Mostrar</summary>
              <p class="prose">{{ comment.body }}</p>
            </details>
            <p v-else class="prose">{{ comment.body }}</p>
            <div class="comment-actions">
              <button v-if="!comment.parent_id" :disabled="busy" @click="reply(comment)">
                Responder</button
              ><button
                :disabled="busy"
                :aria-pressed="!!comment.viewer_favorited"
                @click="
                  action(
                    comment.viewer_favorited ? 'delete' : 'post',
                    `/comments/${comment.id}/favorite`,
                  )
                "
              >
                {{ comment.viewer_favorited ? 'Salvo' : 'Salvar' }}</button
              ><template v-if="comment.user.id === currentUser?.id"
                ><button :disabled="busy" @click="edit(comment)">Editar</button
                ><button class="danger" :disabled="busy" @click="removing = comment">
                  Excluir
                </button></template
              ><button v-else @click="reportTarget = `/comments/${comment.id}/reports`">
                Denunciar
              </button>
            </div>
          </article>
          <PaginationBar
            v-if="comments.data.value"
            :current="number"
            :last="comments.data.value.meta.last_page"
            @change="number = $event"
        /></AsyncState></section></template></AsyncState
  ><ConfirmDialog
    :open="!!reportTarget"
    title="Conte o que aconteceu"
    :busy="busy"
    @close="reportTarget = undefined"
    @confirm="report"
    ><label
      >Motivo da denúncia<textarea v-model="reason" maxlength="1000" rows="4" required />
    </label>
    <p class="muted small">
      A equipe analisará sua denúncia. Seu relato não será publicado.
    </p></ConfirmDialog
  ><ConfirmDialog
    :open="!!removing"
    title="Excluir este comentário?"
    :busy="busy"
    @close="removing = undefined"
    @confirm="remove"
    ><p>Excluir um comentário também remove suas respostas.</p></ConfirmDialog
  >
</template>
