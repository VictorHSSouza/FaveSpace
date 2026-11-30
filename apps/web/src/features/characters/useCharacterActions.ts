import { useAction } from '../../lib/action';
import { changed } from '../../lib/query';
import * as api from './api';
import type { ContentVisibility } from '../../types/shared';
export function useCharacterActions() {
  const action = useAction();
  async function remove(id: number) {
    return action.run(async () => {
      await api.removeCharacterEntry(id);
      await changed(
        'character-lists',
        'feed',
        'review',
        'history',
        'profile',
        'tiers',
        'tier-items',
      );
    });
  }
  async function version(id: number, review: number, visibility?: ContentVisibility) {
    return action.run(async () => {
      if (visibility) await api.changeCharacterReview(id, review, visibility);
      else await api.deleteCharacterReview(id, review);
      await changed('character-lists', 'history', 'review', 'feed', 'favorites');
    });
  }
  return { ...action, remove, version };
}
