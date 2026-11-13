<script setup lang="ts">
import { Heart, MessageCircle, Repeat2, Bookmark } from 'lucide-vue-next';
import type { Review, ReviewKind } from '../../types/api';
import { send } from '../../lib/http';
import { useAction } from '../../lib/action';
import { changed } from '../../lib/query';
import { canWrite } from '../auth/session';
import FieldErrors from '../../components/ui/FieldErrors.vue';
const props = defineProps<{ review: Review; kind: ReviewKind; discussion?: boolean }>();
const { busy, error, run } = useAction();
async function toggle(action: 'like' | 'share' | 'favorite', active?: boolean) {
  await run(async () => {
    await send(active ? 'delete' : 'post', `/reviews/${props.kind}/${props.review.id}/${action}`);
    await changed('review', 'feed', 'favorites', 'notifications');
  });
}
</script>
<template>
  <div class="review-actions">
    <RouterLink
      v-if="!discussion"
      :to="`/reviews/${kind}/${review.id}`"
      aria-label="Ver comentários"
      ><MessageCircle /><span v-if="review.comments_count != null">{{
        review.comments_count
      }}</span></RouterLink
    ><span v-else class="muted small"><MessageCircle />{{ review.comments_count ?? 0 }}</span
    ><button
      :aria-pressed="Boolean(review.viewer_liked)"
      aria-label="Curtir review"
      :disabled="busy || !canWrite()"
      @click="toggle('like', review.viewer_liked)"
    >
      <Heart /><span v-if="review.likes_count != null">{{ review.likes_count }}</span></button
    ><button
      v-if="review.viewer_shared || (review.visibility !== 'private' && review.can_share !== false)"
      :aria-pressed="Boolean(review.viewer_shared)"
      aria-label="Compartilhar referência da review"
      :disabled="busy || !canWrite()"
      @click="toggle('share', review.viewer_shared)"
    >
      <Repeat2 /><span v-if="review.shares_count != null">{{ review.shares_count }}</span></button
    ><button
      :aria-pressed="Boolean(review.viewer_favorited)"
      aria-label="Salvar review privadamente"
      :disabled="busy || !canWrite()"
      @click="toggle('favorite', review.viewer_favorited)"
    >
      <Bookmark />
    </button>
  </div>
  <FieldErrors :error="error" />
</template>
<style scoped>
.review-actions {
  display: flex;
  align-items: center;
  justify-content: space-between;
  gap: 9px;
  margin: 10px -5px 0;
}
.review-actions button,
.review-actions a,
.review-actions > span {
  display: inline-flex;
  gap: 7px;
  align-items: center;
  border: 0;
  background: none;
  color: var(--muted);
  font-size: 12px;
  padding: 6px;
  min-width: 34px;
}
.review-actions button[aria-pressed='true'] {
  color: var(--accent);
}
.review-actions button[aria-label='Curtir review'][aria-pressed='true'] {
  color: var(--danger);
}
.review-actions button[aria-label='Curtir review'][aria-pressed='true'] svg {
  fill: currentColor;
}
.review-actions svg {
  width: 18px;
  height: 18px;
  stroke-width: 1.7;
}
</style>
