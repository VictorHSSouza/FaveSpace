<script setup lang="ts">
import { useReviewDiscussion } from './useReviewDiscussion';
import FormField from '../../components/ui/FormField.vue';
import PageHeading from '../../components/ui/PageHeading.vue';
import StatusMessage from '../../components/ui/StatusMessage.vue';
import { useReviewQuery, useCommentsQuery } from './queries';

import AppButton from '../../components/ui/AppButton.vue';
import AppTextarea from '../../components/ui/AppTextarea.vue';

import { ref } from 'vue';
import { useRoute } from 'vue-router';
import type { ReviewKind } from './types';

import { date, visibilityLabels } from '../../lib/format';
import { currentUser, canWrite } from '../auth/session';

import AsyncState from '../../components/ui/AsyncState.vue';
import AvatarImage from '../../components/ui/AvatarImage.vue';
import FieldErrors from '../../components/ui/FieldErrors.vue';
import PaginationBar from '../../components/ui/PaginationBar.vue';
import ConfirmDialog from '../../components/ui/ConfirmDialog.vue';
import ReviewActions from './ReviewActions.vue';
const route = useRoute(),
  kind = String(route.params.kind) as ReviewKind,
  id = Number(route.params.id);
const review = useReviewQuery(kind, id);
const currentPage = ref(1);
const comments = useCommentsQuery(kind, id, currentPage, review);
const {
  form,
  busy,
  error,
  shown,
  editing,
  editBody,
  editSpoiler,
  deleting,
  reportTarget,
  reason,
  addComment,
  saveEdit,
  remove,
  favorite,
  report,
} = useReviewDiscussion(kind, id);
</script>
<template>
  <PageHeading><h1>Review</h1></PageHeading>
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
        <ReviewActions :review="review.data.value" :kind="kind" discussion /><AppButton
          class="small"
          :disabled="!canWrite()"
          @click="reportTarget = 'review'"
          variant="ghost"
        >
          Denunciar review</AppButton
        ><FieldErrors :error="error" />
      </section>
      <h2 class="section-label">Comentários</h2>
      <form class="content-pad stack" @submit.prevent="addComment">
        <StatusMessage v-if="form.parent_id">
          Respondendo ao comentário #{{ form.parent_id }}
          <AppButton type="button" @click="form.parent_id = null" variant="ghost">
            Cancelar resposta
          </AppButton>
        </StatusMessage>
        <FormField v-slot="{ control }" label="Seu comentário">
          <AppTextarea
            v-bind="control"
            v-model="form.body"
            rows="3"
            required
            maxlength="2000"
            :disabled="!canWrite()"
          /> </FormField
        ><label class="check"
          ><input v-model="form.contains_spoilers" type="checkbox" />Contém spoiler</label
        ><AppButton :disabled="busy || !canWrite()" variant="primary"
          >Publicar comentário</AppButton
        >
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
          <AppButton
            v-if="comment.contains_spoilers && !shown.has(comment.id)"
            class="small"
            @click="shown.add(comment.id)"
            variant="ghost"
          >
            Mostrar comentário com spoiler
          </AppButton>
          <p v-else class="body-text" style="margin-top: 9px">{{ comment.body }}</p>
          <div class="actions" style="margin-top: 9px">
            <AppButton
              v-if="!comment.parent_id"
              class="small"
              :disabled="!canWrite()"
              @click="form.parent_id = comment.id"
              variant="ghost"
            >
              Responder</AppButton
            ><AppButton
              class="small"
              :aria-pressed="Boolean(comment.viewer_favorited)"
              :disabled="busy || !canWrite()"
              @click="favorite(comment)"
              variant="ghost"
            >
              {{ comment.viewer_favorited ? 'Texto salvo' : 'Salvar texto' }}</AppButton
            ><template v-if="comment.user?.id === currentUser?.id"
              ><AppButton
                class="small"
                :disabled="!canWrite()"
                @click="
                  editing = comment;
                  editBody = comment.body;
                  editSpoiler = comment.contains_spoilers;
                "
                variant="ghost"
              >
                Editar</AppButton
              ><AppButton
                class="small"
                :disabled="!canWrite()"
                @click="deleting = comment"
                variant="ghost"
              >
                Excluir
              </AppButton></template
            ><AppButton
              class="small"
              :disabled="!canWrite()"
              @click="reportTarget = comment"
              variant="ghost"
            >
              Denunciar
            </AppButton>
          </div>
        </article>
        <PaginationBar
          :meta="comments.data.value?.meta"
          @change="currentPage = $event" /></AsyncState></template></AsyncState
  ><ConfirmDialog v-if="editing" title="Editar comentário" :busy="busy" @close="editing = undefined"
    ><form class="stack" @submit.prevent="saveEdit">
      <FieldErrors :error="error" /><FormField v-slot="{ control }" label="Comentário">
        <AppTextarea
          v-bind="control"
          v-model="editBody"
          required
          maxlength="2000"
          rows="4"
        /> </FormField
      ><label class="check"><input v-model="editSpoiler" type="checkbox" />Contém spoiler</label
      ><AppButton :disabled="busy" variant="primary">Salvar</AppButton>
    </form></ConfirmDialog
  ><ConfirmDialog
    v-if="deleting"
    title="Excluir comentário?"
    :busy="busy"
    @close="deleting = undefined"
    ><p>Excluir um comentário raiz também remove suas respostas.</p>
    <FieldErrors :error="error" /><AppButton :disabled="busy" @click="remove" variant="danger">
      Excluir comentário
    </AppButton></ConfirmDialog
  ><ConfirmDialog
    v-if="reportTarget"
    title="Denunciar conteúdo"
    :busy="busy"
    @close="reportTarget = undefined"
    ><form class="stack" @submit.prevent="report">
      <FieldErrors :error="error" /><FormField v-slot="{ control }" label="Motivo da denúncia">
        <AppTextarea
          v-bind="control"
          v-model="reason"
          required
          maxlength="1000"
          rows="4"
        /> </FormField
      ><AppButton :disabled="busy" variant="primary">Enviar denúncia</AppButton>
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
