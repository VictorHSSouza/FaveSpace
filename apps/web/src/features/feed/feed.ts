import type { FeedItem } from './types';
import type { Page } from '../../types/shared';
export function feedReviewText(item: FeedItem) {
  return 'current_review' in item ? (item.current_review?.review ?? null) : item.review;
}
export function legacyReviewId(item: FeedItem) {
  return 'current_review' in item ? null : item.review_id;
}
export function uniqueFeed(pages: Page<FeedItem>[]): FeedItem[] {
  const seen = new Set<number>();
  return pages
    .flatMap((page) => page.data)
    .filter((item) => {
      if (seen.has(item.id)) return false;
      seen.add(item.id);
      return true;
    });
}
