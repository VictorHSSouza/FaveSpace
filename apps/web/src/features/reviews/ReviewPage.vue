<script setup lang="ts">
import { computed, reactive, ref } from 'vue';
import { useQuery } from '@tanstack/vue-query';
import { useRoute } from 'vue-router';
import type { Review, ReviewKind, Comment } from '../../types/api';
import { resource, page, send } from '../../lib/http';
import { date, visibilityLabels } from '../../lib/format';
import { currentUser, canWrite } from '../auth/session';
import { useAction } from '../../lib/action';
import { changed } from '../../lib/query';
import AsyncState from '../../components/ui/AsyncState.vue';
import AvatarImage from '../../components/ui/AvatarImage.vue';
import FieldErrors from '../../components/ui/FieldErrors.vue';
import PaginationBar from '../../components/ui/PaginationBar.vue';
import ConfirmDialog from '../../components/ui/ConfirmDialog.vue';
import ReviewActions from './ReviewActions.vue';
const route = useRoute(),
  kind = String(route.params.kind) as ReviewKind,
  id = Number(route.params.id),
  base = `/reviews/${kind}/${id}`;
const review = useQuery({
  queryKey: ['review', kind, id],
  queryFn: ({ signal }) => resource<Review>(base, signal),
});
const currentPage = ref(1);
const comments = useQuery({
  queryKey: ['comments', kind, id, currentPage],
  queryFn: ({ signal }) => page<Comment>(base + '/comments', { page: currentPage.value }, signal),
  enabled: computed(() => Boolean(review.data.value) && !review.error.value),
});
const form = reactive({ body: '', contains_spoilers: false, parent_id: null as number | null });
const { busy, error, run } = useAction();
const shown = ref(new Set<number>()),
  editing = ref<Comment>(),
  editBody = ref(''),
  editSpoiler = ref(false),
  deleting = ref<Comment>(),
  reportTarget = ref<Comment | 'review'>(),
  reason = ref('');
async function addComment() {
  await run(async () => {
    await send('post', base + '/comments', { ...form });
    form.body = '';
    form.parent_id = null;
    form.contains_spoilers = false;
    await changed('comments', 'review', 'feed', 'notifications');
  });
}
async function saveEdit() {
  await run(async () => {
    await send('patch', `/comments/${editing.value!.id}`, {
      body: editBody.value,
      contains_spoilers: editSpoiler.value,
    });
    editing.value = undefined;
    await changed('comments', 'favorites');
  });
}
async function remove() {
  await run(async () => {
    await send('delete', `/comments/${deleting.value!.id}`);
    deleting.value = undefined;
    await changed('comments', 'review', 'feed', 'favorites');
  });
}
async function favorite(comment: Comment) {
  await run(async () => {
    await send(comment.viewer_favorited ? 'delete' : 'post', `/comments/${comment.id}/favorite`);
    await changed('comments', 'favorites');
  });
}
async function report() {
  await run(async () => {
    const path =
      reportTarget.value === 'review'
        ? base + '/reports'
        : `/comments/${(reportTarget.value as Comment).id}/reports`;
    await send('post', path, { reason: reason.value });
    reportTarget.value = undefined;
    reason.value = '';
  });
}
</script>
<template>
  <header class="page-heading"><h1>Review</h1></header>
  <AsyncState
    :loading="review.isPending.value"
    :error="review.error.value"
    @retry="review.refetch()"
    ><template v-if="review.data.value"
      ><section class="content-pad stack">
        <RouterLink
          v-if="review.data.value.user"
          class="person"
          :to="`/perfil/${review.data.value.user.id}`"
          ><AvatarImage :name="review.data.value.user.name" :src="review.data.value.user.avatar" />
          <div>
            <strong>{{ review.data.value.user.name }}</strong>
            <p class="muted small">{{ date(review.data.value.created_at) }}</p>
          </div></RouterLink
        >
        <p class="badge">
          Versão {{ review.data.value.version_number }} ·
          {{ review.data.value.is_current ? 'Atual' : 'Histórica' }} ·
          {{ visibilityLabels[review.data.value.visibility] }}
        </p>
        <p class="body-text">{{ review.data.value.review }}</p>
        <ReviewActions :review="review.data.value" :kind="kind" discussion /><button
          class="text-button small"
          :disabled="!canWrite()"
          @click="reportTarget = 'review'"
        >
          Denunciar review</button
        ><FieldErrors :error="error" />
      </section>
      <h2 class="section-label">Comentários</h2>
      <form class="content-pad stack" @submit.prevent="addComment">
        <p v-if="form.parent_id" class="notice">
          Respondendo ao comentário #{{ form.parent_id }}
          <button type="button" class="text-button" @click="form.parent_id = null">
            Cancelar resposta
          </button>
        </p>
        <label
          >Seu comentário<textarea
            v-model="form.body"
            rows="3"
            required
            maxlength="2000"
            :disabled="!canWrite()"
          /></label
        ><label class="check"
          ><input v-model="form.contains_spoilers" type="checkbox" />Contém spoiler</label
        ><button class="button primary" :disabled="busy || !canWrite()">Publicar comentário</button>
      </form>
      <AsyncState
        :loading="comments.isPending.value"
        :error="comments.error.value"
        :empty="!comments.data.value?.data.length"
        empty-title="Nenhum comentário acessível"
        @retry="comments.refetch()"
        ><article
          v-for="comment in comments.data.value?.data"
          :id="`comment-${comment.id}`"
          :key="comment.id"
          :class="['row', { 'reply-row': comment.parent_id }]"
        >
          <div class="person">
            <AvatarImage
              :name="comment.user?.name || 'Pessoa'"
              :src="comment.user?.avatar"
              small
            /><RouterLink v-if="comment.user" :to="`/perfil/${comment.user.id}`"
              ><strong class="small">{{ comment.user.name }}</strong></RouterLink
            ><span class="muted small">{{ date(comment.created_at) }}</span>
          </div>
          <p v-if="comment.parent_id" class="muted small">
            Resposta ao comentário #{{ comment.parent_id }}
          </p>
          <button
            v-if="comment.contains_spoilers && !shown.has(comment.id)"
            class="text-button small"
            @click="shown.add(comment.id)"
          >
            Mostrar comentário com spoiler
          </button>
          <p v-else class="body-text" style="margin-top: 9px">{{ comment.body }}</p>
          <div class="actions" style="margin-top: 9px">
            <button
              v-if="!comment.parent_id"
              class="text-button small"
              :disabled="!canWrite()"
              @click="form.parent_id = comment.id"
            >
              Responder</button
            ><button
              class="text-button small"
              :aria-pressed="Boolean(comment.viewer_favorited)"
              :disabled="busy || !canWrite()"
              @click="favorite(comment)"
            >
              {{ comment.viewer_favorited ? 'Texto salvo' : 'Salvar texto' }}</button
            ><template v-if="comment.user?.id === currentUser?.id"
              ><button
                class="text-button small"
                :disabled="!canWrite()"
                @click="
                  editing = comment;
                  editBody = comment.body;
                  editSpoiler = comment.contains_spoilers;
                "
              >
                Editar</button
              ><button
                class="text-button danger small"
                :disabled="!canWrite()"
                @click="deleting = comment"
              >
                Excluir
              </button></template
            ><button
              class="text-button small"
              :disabled="!canWrite()"
              @click="reportTarget = comment"
            >
              Denunciar
            </button>
          </div>
        </article>
        <PaginationBar
          :meta="comments.data.value?.meta"
          @change="currentPage = $event" /></AsyncState></template></AsyncState
  ><ConfirmDialog v-if="editing" title="Editar comentário" :busy="busy" @close="editing = undefined"
    ><form class="stack" @submit.prevent="saveEdit">
      <FieldErrors :error="error" /><label
        >Comentário<textarea v-model="editBody" required maxlength="2000" rows="4" /></label
      ><label class="check"><input v-model="editSpoiler" type="checkbox" />Contém spoiler</label
      ><button class="button primary" :disabled="busy">Salvar</button>
    </form></ConfirmDialog
  ><ConfirmDialog
    v-if="deleting"
    title="Excluir comentário?"
    :busy="busy"
    @close="deleting = undefined"
    ><p>Excluir um comentário raiz também remove suas respostas.</p>
    <FieldErrors :error="error" /><button class="danger" :disabled="busy" @click="remove">
      Excluir comentário
    </button></ConfirmDialog
  ><ConfirmDialog
    v-if="reportTarget"
    title="Denunciar conteúdo"
    :busy="busy"
    @close="reportTarget = undefined"
    ><form class="stack" @submit.prevent="report">
      <FieldErrors :error="error" /><label
        >Motivo da denúncia<textarea v-model="reason" required maxlength="1000" rows="4" /></label
      ><button class="button primary" :disabled="busy">Enviar denúncia</button>
    </form></ConfirmDialog
  >
</template>
<style scoped>
.reply-row {
  padding-left: 42px;
}
@media (max-width: 490px) {
  .reply-row {
    padding-left: 28px;
  }
  .person {
    flex-wrap: wrap;
  }
}
</style>
