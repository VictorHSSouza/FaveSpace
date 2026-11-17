import * as api from './api';

import type { Review, ReviewKind } from './types';
import { useAction } from '../../lib/action';
import { invalidateAfter } from '../../lib/query';

export function useReviewInteractions(props: { review: Review; kind: ReviewKind }) {
  const { busy, error, run } = useAction();
  async function toggle(action: 'like' | 'share' | 'favorite', active?: boolean) {
    await run(async () => {
      await api.interactWithReview(props.kind, props.review.id, action, Boolean(active));
      await invalidateAfter('reviewInteracted');
    });
  }

  return { busy, error, toggle };
}
