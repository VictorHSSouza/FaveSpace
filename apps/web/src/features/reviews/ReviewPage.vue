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
import CommentCard from './CommentCard.vue';
import { canWrite } from '../auth/session';

import AsyncState from '../../components/ui/AsyncState.vue';
import AvatarImage from '../../components/ui/AvatarImage.vue';
import FieldErrors from '../../components/ui/FieldErrors.vue';
import PaginationBar from '../../components/ui/PaginationBar.vue';
import ConfirmDialog from '../../components/ui/ConfirmDialog.vue';
import ReviewActions from './ReviewActions.vue';
const route = useRoute(),
  kind = String(route.params.kind) as ReviewKind,
  id = Number(route.params.id);
const commentField = ref<InstanceType<typeof AppTextarea>>();
function replyComment(id: number) {
  form.parent_id = id;
  commentField.value?.focus();
}
const review = useReviewQuery(kind, id);
const currentPage = ref(1);
const comments = useCommentsQuery(kind, id, currentPage, review);
const {
  form,
  busy,
  error,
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
      ><section class="flex flex-col gap-5 py-6">
        <RouterLink
          v-if="review.data.value.user"
          class="flex min-w-0 items-center gap-3"
          :to="`/perfil/${review.data.value.user.id}`"
          ><AvatarImage :name="review.data.value.user.name" :src="review.data.value.user.avatar" />
          <div>
            <strong>{{ review.data.value.user.name }}</strong>
            <p class="text-xs text-muted">{{ date(review.data.value.created_at) }}</p>
          </div></RouterLink
        >
        <p class="inline-flex items-center gap-1.5 text-xs text-muted [&>svg]:size-3.5">
          Versão {{ review.data.value.version_number }} ·
          {{ review.data.value.is_current ? 'Atual' : 'Histórica' }} ·
          {{ visibilityLabels[review.data.value.visibility] }}
        </p>
        <p class="wrap-anywhere whitespace-pre-wrap">{{ review.data.value.review }}</p>
        <ReviewActions :review="review.data.value" :kind="kind" discussion /><AppButton
          class="text-xs"
          :disabled="!canWrite()"
          @click="reportTarget = 'review'"
          variant="ghost"
        >
          Denunciar review</AppButton
        ><FieldErrors :error="error" />
      </section>
      <h2 class="mt-8 mb-5 text-xl font-semibold">Comentários</h2>
      <form class="flex flex-col gap-5 py-6" @submit.prevent="addComment">
        <StatusMessage v-if="form.parent_id">
          Respondendo ao comentário #{{ form.parent_id }}
          <AppButton type="button" @click="form.parent_id = null" variant="ghost">
            Cancelar resposta
          </AppButton>
        </StatusMessage>
        <FormField v-slot="{ control }" label="Seu comentário">
          <AppTextarea
            v-bind="control"
            ref="commentField"
            v-model="form.body"
            rows="3"
            required
            maxlength="2000"
            :disabled="!canWrite()"
          /> </FormField
        ><label
          class="inline-flex items-center gap-2.5 text-sm font-medium [&>input]:size-4 [&>input]:accent-action"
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
        ><CommentCard
          v-for="comment in comments.data.value?.data"
          :key="comment.id"
          :comment="comment"
          :busy="busy"
          @reply="replyComment"
          @favorite="favorite"
          @edit="
            (item) => {
              editing = item;
              editBody = item.body;
              editSpoiler = item.contains_spoilers;
            }
          "
          @remove="deleting = $event"
          @report="reportTarget = $event" />
        <PaginationBar
          :meta="comments.data.value?.meta"
          @change="currentPage = $event" /></AsyncState></template></AsyncState
  ><ConfirmDialog v-if="editing" title="Editar comentário" :busy="busy" @close="editing = undefined"
    ><form class="flex flex-col gap-5" @submit.prevent="saveEdit">
      <FieldErrors :error="error" /><FormField v-slot="{ control }" label="Comentário">
        <AppTextarea
          v-bind="control"
          v-model="editBody"
          required
          maxlength="2000"
          rows="4"
        /> </FormField
      ><label
        class="inline-flex items-center gap-2.5 text-sm font-medium [&>input]:size-4 [&>input]:accent-action"
        ><input v-model="editSpoiler" type="checkbox" />Contém spoiler</label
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
    ><form class="flex flex-col gap-5" @submit.prevent="report">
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
