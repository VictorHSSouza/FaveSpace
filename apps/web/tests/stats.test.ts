import { describe, expect, it } from 'vitest';
import type { LibraryStats } from '@/api/types';
import {
  barPercent,
  genreBars,
  genreScoreBars,
  histogramBars,
  modeScore,
  statusBars,
} from '@/lib/stats';

const histogram = (counts: Record<number, number>) =>
  Array.from({ length: 10 }, (_, i) => ({ score: i + 1, count: counts[i + 1] ?? 0 }));

const stats: LibraryStats = {
  total: 5,
  scored_count: 4,
  average_score: 8.13,
  perfect_count: 1,
  score_histogram: histogram({ 6: 1, 8: 2, 10: 1 }),
  statuses: [
    { id: 2, name: 'Completed', count: 3 },
    { id: null, name: null, count: 2 },
  ],
  genres: [
    { id: 1, name: 'Ação', count: 4, average_score: 7.5 },
    { id: 2, name: 'Drama', count: 1, average_score: 9 },
    { id: 3, name: 'Ecchi', count: 1, average_score: null },
  ],
  top_genre: 'Ação',
};

describe('barPercent', () => {
  it('escala pelo maior valor e garante um mínimo visível', () => {
    expect(barPercent(50, 100)).toBe(50);
    expect(barPercent(1, 1000)).toBe(2);
    expect(barPercent(0, 10)).toBe(0);
    expect(barPercent(3, 0)).toBe(0);
  });
});

describe('estatísticas', () => {
  it('mantém as dez faixas de nota na ordem da escala', () => {
    const bars = histogramBars(stats);
    expect(bars.map((bar) => bar.label)).toEqual([
      '1',
      '2',
      '3',
      '4',
      '5',
      '6',
      '7',
      '8',
      '9',
      '10',
    ]);
    expect(bars[7]).toMatchObject({ value: 2, percent: 100 });
    expect(bars[5]).toMatchObject({ value: 1, percent: 50 });
    expect(bars[0]!.percent).toBe(0);
  });

  it('a nota mais frequente desempata pela maior e some sem notas', () => {
    expect(modeScore(stats)).toBe(8);
    expect(modeScore({ ...stats, score_histogram: histogram({ 7: 1, 9: 1 }) })).toBe(9);
    expect(modeScore({ ...stats, score_histogram: histogram({}) })).toBeNull();
  });

  it('gêneros por quantidade trazem a média como dica', () => {
    expect(genreBars(stats).map((bar) => [bar.label, bar.value, bar.hint])).toEqual([
      ['Ação', 4, 'média 7.5'],
      ['Drama', 1, 'média 9.0'],
      ['Ecchi', 1, undefined],
    ]);
  });

  it('nota média por gênero ignora gêneros sem nota e usa a escala de 0 a 10', () => {
    const bars = genreScoreBars(stats);
    expect(bars.map((bar) => bar.label)).toEqual(['Drama', 'Ação']);
    expect(bars.map((bar) => bar.percent)).toEqual([90, 75]);
    expect(bars[0]!.hint).toBe('1 anime');
  });

  it('traduz os status e nomeia as entradas sem status', () => {
    expect(statusBars(stats).map((bar) => [bar.key, bar.label, bar.value])).toEqual([
      ['2', 'Completo', 3],
      ['none', 'Sem status', 2],
    ]);
  });
});
