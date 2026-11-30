import type { FeedItem } from './types';
import type { Page } from '../../types/shared';
export function feedReviewText(item: FeedItem) {
  return 'current_review' in item ? (item.current_review?.review ?? null) : item.review;
}
export function legacyReviewId(item: FeedItem) {
  return 'current_review' in item ? null : item.review_id;
}
export function uniqueFeed(pages: Page<FeedItem>[]): FeedItem[] {
  const seen = new Set<string>();
  return pages
    .flatMap((page) => page.data)
    .filter((item) => {
      const identity = `${item.type}:${item.id}`;
      if (seen.has(identity)) return false;
      seen.add(identity);
      return true;
    });
}
