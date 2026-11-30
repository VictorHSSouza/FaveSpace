import type { ListEntry, SeasonEntry } from './types';
import type { Visibility } from '../../types/shared';
export interface ListForm {
  status_id: number | null;
  progress: number | null;
  score: number | null;
  tier_mode?: 'automatic' | 'manual';
  tier_id?: number | null;
  favorite: boolean;
  visibility: Visibility;
  review: string;
  review_visibility: Visibility;
  history_visibility: Visibility;
}
export function listForm(entry?: ListEntry | SeasonEntry, parent?: ListEntry): ListForm {
  const list = entry && 'visibility' in entry ? entry : parent;
  const review = entry?.reviews?.find((item) => item.is_current);
  return {
    tier_mode: entry?.tier_mode ?? 'automatic',
    tier_id: entry?.tier_id ?? null,
    status_id: entry?.status_id ?? null,
    progress: entry?.progress ?? null,
    score: entry && 'score_manual' in entry && !entry.score_manual ? null : (entry?.score ?? null),
    favorite: list?.favorite ?? false,
    visibility: list?.visibility ?? 'private',
    review: review?.review ?? '',
    review_visibility: review?.visibility ?? list?.visibility ?? 'private',
    history_visibility: entry?.history_visibility ?? list?.visibility ?? 'private',
  };
}
function normalized(form: ListForm): ListForm {
  return {
    ...form,
    status_id: numberOrNull(form.status_id),
    score: numberOrNull(form.score),
    progress: numberOrNull(form.progress),
  };
}
export function numberOrNull(value: unknown) {
  return value === '' || value == null ? null : Number(value);
}
export function listPatch(
  initial: ListForm,
  draft: ListForm,
  currentReviewId: number | null,
  season = false,
): Record<string, unknown> {
  const next = normalized(draft),
    before = normalized(initial),
    patch: Record<string, unknown> = {};
  const keys: (keyof ListForm)[] = [
    'tier_mode',
    'tier_id',
    'status_id',
    'progress',
    'score',
    'review',
    'review_visibility',
    'history_visibility',
    ...(!season ? (['favorite', 'visibility'] as const) : []),
  ];
  for (const key of keys) if (next[key] !== before[key]) patch[key] = next[key];
  if (patch.tier_mode === 'automatic') patch.tier_id = null;
  if ('review' in patch) patch.expected_review_id = currentReviewId;
  return patch;
}
export function createListBody(franchiseId: number, initial: ListForm, draft: ListForm) {
  const patch = listPatch(initial, draft, null);
  delete patch.expected_review_id;
  return { franchise_id: franchiseId, visibility: draft.visibility, ...patch };
}
export function rebaseDraft(initial: ListForm, draft: ListForm, latest: ListForm): ListForm {
  const result = { ...latest };
  for (const key of Object.keys(initial) as (keyof ListForm)[])
    if (draft[key] !== initial[key]) Object.assign(result, { [key]: draft[key] });
  return result;
}
