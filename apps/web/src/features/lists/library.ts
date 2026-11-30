import type { ListEntry } from './types';
import type { Page } from '../../types/shared';
import { workTitle } from '../catalog/presentation';

export function libraryTitle(franchise: ListEntry['franchise']) {
  return workTitle(franchise);
}

export function libraryRows(entries: ListEntry[], meta?: Page<ListEntry>['meta']) {
  return entries.map((entry, index) => {
    const seasons = entry.seasons ?? [];
    const total =
      seasons.length &&
      seasons.every((season) => season.anime.episodes != null && season.anime.episodes > 0)
        ? seasons.reduce((sum, season) => sum + season.anime.episodes!, 0)
        : undefined;
    return {
      entry,
      total,
      position: ((meta?.current_page ?? 1) - 1) * (meta?.per_page ?? 25) + index + 1,
      currentReview: entry.reviews?.find((review) => review.is_current),
      percent:
        total && entry.progress != null
          ? Math.min(100, Math.max(0, (entry.progress / total) * 100))
          : undefined,
    };
  });
}
