import type { CharacterEntry } from './types';
import type { ContentVisibility } from '../../types/shared';
export function characterForm(entry?: CharacterEntry) {
  const review = entry?.reviews?.find((item) => item.is_current);
  return {
    score: entry?.score ?? null,
    review: review?.review ?? '',
    visibility: entry?.visibility ?? ('private' as ContentVisibility),
    review_visibility: review?.visibility ?? entry?.visibility ?? ('private' as ContentVisibility),
    history_visibility:
      entry?.history_visibility ?? entry?.visibility ?? ('private' as ContentVisibility),
    tier_mode: entry?.tier_mode ?? ('automatic' as 'automatic' | 'manual'),
    tier_id: entry?.tier_id ?? null,
  };
}
export function characterPatch(
  initial: ReturnType<typeof characterForm>,
  draft: ReturnType<typeof characterForm>,
  reviewId: number | null,
) {
  const body: Record<string, unknown> = {};
  for (const key of Object.keys(initial) as (keyof typeof initial)[])
    if (initial[key] !== draft[key]) body[key] = draft[key];
  if ('score' in body)
    body.score = draft.score == null || String(draft.score) === '' ? null : Number(draft.score);
  if ('review' in body) body.expected_review_id = reviewId;
  if (body.tier_mode === 'automatic') body.tier_id = null;
  return body;
}

export function characterCreateBody(
  characterId: number,
  initial: ReturnType<typeof characterForm>,
  draft: ReturnType<typeof characterForm>,
) {
  return {
    ...characterPatch(initial, draft, null),
    character_id: characterId,
    visibility: draft.visibility,
    review_visibility: draft.review_visibility,
    history_visibility: draft.history_visibility,
  };
}
