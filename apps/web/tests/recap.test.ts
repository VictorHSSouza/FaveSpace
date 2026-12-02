import { describe, expect, it } from 'vitest';
import type { Recap } from '@/api/types';
import { bannerYear, hasRecap, peakMonth, recapSlides, recapYears, timeText } from '@/lib/recap';

const empty: Recap = {
  year: 2026,
  completed_count: 0,
  started_count: 0,
  episodes: 0,
  hours: 0,
  months: Array(12).fill(0),
  top_genres: [],
  top_animes: [],
  top_character: null,
  reviews_count: 0,
  challenges: [],
  following: null,
};

describe('recap', () => {
  it('skips slides with nothing to show', () => {
    expect(hasRecap(empty)).toBe(false);
    expect(recapSlides(empty)).toEqual(['intro', 'completed', 'summary']);
    const full: Recap = {
      ...empty,
      completed_count: 2,
      episodes: 36,
      top_genres: [{ name: 'Action', count: 2 }],
      top_animes: [
        { id: 1, franchise_id: 1, title: 'A', title_english: null, image: null, score: 9 },
      ],
      reviews_count: 1,
      following: { count: 2, percent_above: 50, average: 1.5 },
    };
    expect(hasRecap(full)).toBe(true);
    expect(recapSlides(full)).toEqual([
      'intro',
      'completed',
      'time',
      'genres',
      'top',
      'activity',
      'following',
      'summary',
    ]);
  });

  it('finds the busiest month', () => {
    expect(peakMonth(Array(12).fill(0))).toBeNull();
    expect(peakMonth([0, 2, 0, 2, 1, 0, 0, 0, 0, 0, 0, 0])).toBe(1);
  });

  it('describes watch time', () => {
    expect(timeText(1)).toBe('1 hora');
    expect(timeText(14)).toBe('14 horas');
    expect(timeText(72)).toBe('≈ 3 dias');
  });

  it('announces the recap in December and January only', () => {
    expect(bannerYear(new Date(2026, 11, 2))).toBe(2026);
    expect(bannerYear(new Date(2027, 0, 15))).toBe(2026);
    expect(bannerYear(new Date(2026, 5, 1))).toBeNull();
    expect(recapYears(new Date(2026, 11, 2), 2024)).toEqual([2026, 2025, 2024]);
  });
});
