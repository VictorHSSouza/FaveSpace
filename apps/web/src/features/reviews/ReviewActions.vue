<script setup lang="ts">
import { useReviewInteractions } from './useReviewInteractions';

import AppButton from '../../components/ui/AppButton.vue';

import { Heart, MessageCircle, Repeat2, Bookmark } from 'lucide-vue-next';
import type { Review, ReviewKind } from './types';

import { canWrite } from '../auth/session';
import FieldErrors from '../../components/ui/FieldErrors.vue';
const props = defineProps<{ review: Review; kind: ReviewKind; discussion?: boolean }>();
const { busy, error, toggle } = useReviewInteractions(props);
</script>
<template>
  <div
    class="mt-3 flex flex-wrap items-center gap-3 text-muted [&_svg]:size-4 [&>a]:inline-flex [&>a]:min-h-touch [&>a]:min-w-touch [&>a]:items-center [&>a]:gap-2 [&>button]:border-0 [&>button]:bg-transparent [&>button]:p-2 [&>button]:text-muted [&>button[aria-pressed=true]]:text-accent"
  >
    <RouterLink
      v-if="!discussion"
      :to="`/reviews/${kind}/${review.id}`"
      aria-label="Ver comentários"
      ><MessageCircle /><span v-if="review.comments_count != null">{{
        review.comments_count
      }}</span></RouterLink
    ><span v-else class="inline-flex items-center gap-2 text-xs text-muted"
      ><MessageCircle />{{ review.comments_count ?? 0 }}</span
    ><AppButton
      :aria-pressed="Boolean(review.viewer_liked)"
      aria-label="Curtir review"
      :class="review.viewer_liked ? 'text-danger [&>svg]:fill-current' : ''"
      :disabled="busy || !canWrite()"
      @click="toggle('like', review.viewer_liked)"
    >
      <Heart /><span v-if="review.likes_count != null">{{ review.likes_count }}</span></AppButton
    ><AppButton
      v-if="review.viewer_shared || (review.visibility !== 'private' && review.can_share !== false)"
      :aria-pressed="Boolean(review.viewer_shared)"
      aria-label="Compartilhar referência da review"
      :disabled="busy || !canWrite()"
      @click="toggle('share', review.viewer_shared)"
    >
      <Repeat2 /><span v-if="review.shares_count != null">{{
        review.shares_count
      }}</span></AppButton
    ><AppButton
      :aria-pressed="Boolean(review.viewer_favorited)"
      aria-label="Salvar review privadamente"
      :disabled="busy || !canWrite()"
      @click="toggle('favorite', review.viewer_favorited)"
    >
      <Bookmark />
    </AppButton>
  </div>
  <FieldErrors :error="error" />
</template>
