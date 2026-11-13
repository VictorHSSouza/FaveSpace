import { expect, it } from 'vitest';
import { uniqueFeed } from '../src/features/feed/feed';
import type { FeedItem, Page } from '../src/types/api';
it('deduplica listas entre páginas sem confundir IDs de review com listas', () => {
  const item = (id: number) =>
    ({
      id,
      type: 'franchise_list_update',
      user: { id: 7, name: 'Pessoa' },
      franchise: { id: 8, title: 'Anime' },
      progress: 1,
      score: 8,
      review: null,
      review_id: null,
      updated_at: '2026-11-13T00:00:00Z',
    }) satisfies FeedItem;
  const page = (data: FeedItem[]) =>
    ({
      data,
      meta: { current_page: 1, last_page: 2, total: 3, per_page: 25 },
    }) satisfies Page<FeedItem>;
  expect(
    uniqueFeed([page([item(1), item(2)]), page([item(2), item(3)])]).map((item) => item.id),
  ).toEqual([1, 2, 3]);
});
