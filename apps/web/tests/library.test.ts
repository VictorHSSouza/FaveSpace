import { describe, expect, it } from 'vitest';
import { libraryRows } from '../src/features/lists/library';
import type { ListEntry } from '../src/features/lists/types';

const entry = (overrides: Partial<ListEntry> = {}): ListEntry => ({
  id: 12,
  user_id: 7,
  franchise_id: 3,
  franchise: { id: 3, title: 'Obra' },
  status_id: null,
  progress: null,
  score: null,
  score_manual: false,
  favorite: false,
  visibility: 'private',
  ...overrides,
});
describe('library presentation', () => {
  it('uses pagination metadata and preserves an unknown progress', () => {
    const [row] = libraryRows([entry()], {
      current_page: 2,
      per_page: 25,
      last_page: 2,
      total: 26,
    });
    expect(row?.position).toBe(26);
    expect(row?.total).toBeUndefined();
    expect(row?.percent).toBeUndefined();
  });
  it('does not substitute an old review when the current version is absent', () => {
    const historical = {
      id: 99,
      review: 'Antiga',
      visibility: 'private' as const,
      review_publication_id: 1,
      version_number: 1,
      is_current: false,
      created_at: '2026-01-01',
    };
    expect(libraryRows([entry({ reviews: [historical] })])[0]?.currentReview).toBeUndefined();
  });
  it('calculates progress only when every season has a known positive episode count', () => {
    const season = {
      id: 1,
      anime_id: 2,
      anime: { id: 2, franchise_id: 3, title: 'Temporada', episodes: 12 },
      status_id: null,
      progress: null,
      score: null,
    };
    expect(libraryRows([entry({ progress: 6, seasons: [season] })])[0]?.percent).toBe(50);
    expect(
      libraryRows([
        entry({
          progress: 6,
          seasons: [season, { ...season, anime: { ...season.anime, episodes: null } }],
        }),
      ])[0]?.percent,
    ).toBeUndefined();
  });
});
