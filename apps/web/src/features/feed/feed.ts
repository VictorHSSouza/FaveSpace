import type { FeedItem, Page } from '../../types/api';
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
