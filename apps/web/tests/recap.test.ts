import { describe, expect, it } from 'vitest';
import type { Recap } from '@/api/types';
import {
  bannerYear,
  hasRecap,
  peakMonth,
  recapSlides,
  recapYears,
  timeText,
  shiftWeek,
  weekRange,
  weekStart,
} from '@/lib/recap';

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
    expect(bannerYear(new Date(2026, 11, 14))).toBeNull();
    expect(bannerYear(new Date(2026, 11, 15))).toBe(2026);
    expect(bannerYear(new Date(2027, 0, 15))).toBe(2026);
    expect(bannerYear(new Date(2027, 0, 16))).toBeNull();
    expect(bannerYear(new Date(2026, 5, 1))).toBeNull();
    // O ano corrente só entra a partir de 15 de dezembro.
    expect(recapYears([2026, 2024], new Date(2026, 11, 14))).toEqual([2024]);
    expect(recapYears([2026, 2024], new Date(2026, 11, 15))).toEqual([2026, 2024]);
    expect(recapYears([2026], new Date(2027, 0, 2))).toEqual([2026]);
  });
});

describe('weekRange', () => {
  it('escreve a semana por extenso, com um mês só quando não muda', () => {
    expect(weekRange('2026-12-07', '2026-12-13')).toBe('7 a 13 de dezembro');
    expect(weekRange('2026-12-28', '2027-01-03')).toBe('28 de dezembro a 3 de janeiro');
  });
});

describe('semanas', () => {
  it('acha a segunda-feira e anda de semana em semana', () => {
    const thursday = new Date(2026, 11, 17);
    expect(weekStart(0, thursday)).toBe('2026-12-14');
    expect(weekStart(-1, thursday)).toBe('2026-12-07');
    expect(weekStart(0, new Date(2026, 11, 20))).toBe('2026-12-14');
    expect(shiftWeek('2026-12-28', 1)).toBe('2027-01-04');
    expect(shiftWeek('2026-12-07', -1)).toBe('2026-11-30');
  });
});
