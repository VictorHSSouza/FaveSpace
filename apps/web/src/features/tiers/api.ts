import { page, resource, send } from '../../lib/http';
import type { TierCategory, TierSetting, PersonalTier, TierItem, TierState } from './types';
interface Entry extends TierState {
  id: number;
  franchise?: { title: string; title_english?: string | null; image?: string | null };
  anime?: { title: string; title_english?: string | null; image?: string | null };
  character?: { name: string; image?: string | null };
}
export const getScale = (category: TierCategory, signal?: AbortSignal) =>
  resource<TierSetting>(`/me/tier-settings/${category}`, signal);
export const saveScale = (
  category: TierCategory,
  revision: number,
  tiers: Partial<PersonalTier>[],
) =>
  send<{ data: TierSetting }>('put', `/me/tier-settings/${category}`, {
    expected_revision: revision,
    tiers: tiers.map(({ id, name, minimum_score }) => ({
      ...(id == null ? {} : { id }),
      name,
      minimum_score,
    })),
  });
export const moveTierItem = (
  category: TierCategory,
  id: number,
  revision: number,
  before: number | null,
) =>
  send<{ data: TierSetting }>('patch', `/me/tier-settings/${category}/items/${id}/position`, {
    expected_revision: revision,
    before_id: before,
  });
export async function getTierItems(
  category: TierCategory,
  signal?: AbortSignal,
): Promise<TierItem[]> {
  const path =
    category === 'character'
      ? '/character/lists'
      : category === 'anime'
        ? '/anime/lists/seasons'
        : '/anime/lists';
  const entries: Entry[] = [];
  let current = 1,
    last = 1;
  do {
    const result = await page<Entry>(path, { page: current, sort: 'tier', order: 'asc' }, signal);
    entries.push(...result.data);
    last = result.meta.last_page;
    current++;
  } while (current <= last);
  return entries.map((entry) => {
    const work = entry.franchise || entry.anime;
    return {
      ...entry,
      title: work?.title_english?.trim() || work?.title || entry.character?.name || 'Obra',
      image: work?.image || entry.character?.image,
    };
  });
}
