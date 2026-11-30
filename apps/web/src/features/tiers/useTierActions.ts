import type { TierCategory, TierSetting, PersonalTier } from './types';
import { useAction } from '../../lib/action';
import { changed } from '../../lib/query';
import * as api from './api';
export function useTierActions() {
  const action = useAction();
  const invalidate = () =>
    changed('tiers', 'tier-items', 'lists', 'list', 'character-lists', 'profile');
  async function save(category: TierCategory, revision: number, tiers: Partial<PersonalTier>[]) {
    return action.run(async () => {
      await api.saveScale(category, revision, tiers);
      await invalidate();
    });
  }
  async function move(
    category: TierCategory,
    entry: number,
    scale: TierSetting,
    before: number | null,
  ) {
    return action.run(async () => {
      await api.moveTierItem(category, entry, scale.revision, before);
      await invalidate();
    });
  }
  async function reload(category: TierCategory) {
    return api.getScale(category);
  }
  return { ...action, save, move, reload };
}
