import { useQuery } from '@tanstack/vue-query';
import { computed, type Ref } from 'vue';

import type { ReviewKind } from '../reviews/types';

import * as api from './api';

export const queryKeys = {
  review: (kind: ReviewKind, id: number) => ['review', kind, id] as const,
  comments: (kind: ReviewKind, id: number, currentPage: Ref<number>) =>
    ['comments', kind, id, currentPage] as const,
};

export function useReviewQuery(kind: ReviewKind, id: number) {
  return useQuery({
    queryKey: queryKeys.review(kind, id),
    queryFn: ({ signal }) => api.getReview(kind, id, signal),
  });
}

export function useCommentsQuery(
  kind: ReviewKind,
  id: number,
  currentPage: Ref<number>,
  review: ReturnType<typeof useReviewQuery>,
) {
  return useQuery({
    queryKey: queryKeys.comments(kind, id, currentPage),
    queryFn: ({ signal }) => api.getComments(kind, id, currentPage.value, signal),
    enabled: computed(() => Boolean(review.data.value) && !review.error.value),
  });
}
