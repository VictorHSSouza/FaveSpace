import * as api from './api';
import { reactive, ref } from 'vue';

import type { ReviewKind, Comment } from './types';

import { useAction } from '../../lib/action';
import { invalidateAfter } from '../../lib/query';

export function useReviewDiscussion(kind: ReviewKind, id: number) {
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
      await api.addComment(kind, id, { ...form });
      form.body = '';
      form.parent_id = null;
      form.contains_spoilers = false;
      await invalidateAfter('commentAdded');
    });
  }
  async function saveEdit() {
    await run(async () => {
      await api.updateComment(editing.value!.id, {
        body: editBody.value,
        contains_spoilers: editSpoiler.value,
      });
      editing.value = undefined;
      await invalidateAfter('commentChanged');
    });
  }
  async function remove() {
    await run(async () => {
      await api.removeComment(deleting.value!.id);
      deleting.value = undefined;
      await invalidateAfter('commentRemoved');
    });
  }
  async function favorite(comment: Comment) {
    await run(async () => {
      await api.favoriteComment(comment.id, Boolean(comment.viewer_favorited));
      await invalidateAfter('commentChanged');
    });
  }
  async function report() {
    await run(async () => {
      await (reportTarget.value === 'review'
        ? api.reportReview(kind, id, reason.value)
        : api.reportComment((reportTarget.value as Comment).id, reason.value));
      reportTarget.value = undefined;
      reason.value = '';
    });
  }

  return {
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
  };
}
