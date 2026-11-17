import * as api from './api';
import { ref } from 'vue';
import type { Review } from '../reviews/types';
import type { Visibility } from '../../types/shared';

import { useAction } from '../../lib/action';
import { invalidateAfter } from '../../lib/query';

import { useOwnProfile, requireAudience } from '../profiles/privacy';

export function useHistoryActions(props: { listId: number; seasonId?: number }) {
  const { busy, error, run } = useAction();
  const removing = ref<Review>();
  const ownProfile = useOwnProfile();
  async function visibility(review: Review, value: string) {
    await run(async () => {
      await requireAudience(() => ownProfile.refetch(), [value as Visibility]);
      await api.setReviewAudience(props.listId, props.seasonId, review.id, value as Visibility);
      await invalidateAfter('historyUpdated');
    });
  }
  async function remove() {
    await run(async () => {
      await api.removeReview(props.listId, props.seasonId, removing.value!.id);
      removing.value = undefined;
      await invalidateAfter('historyUpdated');
    });
  }

  return { busy, error, removing, visibility, remove };
}
