import { describe, expect, it } from 'vitest';
import { shareRoute } from '@/lib/share';

describe('shareRoute', () => {
  it('leva à página do item, e a tier list à aba da categoria', () => {
    expect(shareRoute({ type: 'franchise', id: 7 })).toMatchObject({ name: 'anime' });
    expect(shareRoute({ type: 'character', id: 7 })).toMatchObject({ name: 'character' });
    expect(shareRoute({ type: 'review', id: 7, kind: 'anime' })).toMatchObject({ name: 'review' });
    expect(shareRoute({ type: 'tiers', id: 7, kind: 'franchise' })).toEqual({
      name: 'user-tiers',
      params: { id: 7 },
      query: {},
    });
    expect(shareRoute({ type: 'favorites', id: 7 })).toEqual({
      name: 'user-favorites',
      params: { id: 7 },
    });
    expect(shareRoute({ type: 'tiers', id: 7, kind: 'character' })).toMatchObject({
      query: { aba: 'personagens' },
    });
  });
});
