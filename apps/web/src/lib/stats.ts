import type { LibraryStats } from '@/api/types';
import { formatScore, plural, statusLabel } from './format';

/** Uma barra de gráfico: rótulo, valor e o comprimento relativo ao maior valor (0–100). */
export interface Bar {
  key: string;
  label: string;
  value: number;
  /** Texto extra ao lado do valor, como a nota média do gênero. */
  hint?: string;
  percent: number;
}

/**
 * Comprimento de cada barra em relação à maior. Barras com valor ganham um mínimo visível,
 * para que um 1 entre centenas não suma; zero continua zero.
 */
export function barPercent(value: number, max: number, minimum = 2) {
  if (value <= 0 || max <= 0) return 0;
  return Math.max(minimum, Math.round((value / max) * 100));
}

/** Sem `scale`, a maior barra ocupa tudo; com `scale` (como 10 para notas), a escala é fixa. */
function bars(items: Omit<Bar, 'percent'>[], scale?: number): Bar[] {
  const max = scale ?? Math.max(0, ...items.map((item) => item.value));
  return items.map((item) => ({ ...item, percent: barPercent(item.value, max) }));
}

/** Quantas franquias em cada nota, da 1 à 10, na ordem da escala. */
export const histogramBars = (stats: LibraryStats) =>
  bars(
    stats.score_histogram.map(({ score, count }) => ({
      key: String(score),
      label: String(score),
      value: count,
    })),
  );

/** Gêneros por quantidade, com a nota média de cada um. */
export const genreBars = (stats: LibraryStats) =>
  bars(
    stats.genres.map((genre) => ({
      key: String(genre.id),
      label: genre.name,
      value: genre.count,
      hint: genre.average_score === null ? undefined : `média ${formatScore(genre.average_score)}`,
    })),
  );

/** Gêneros pela nota média (só os que têm nota), da maior para a menor. */
export const genreScoreBars = (stats: LibraryStats) =>
  bars(
    stats.genres
      .filter((genre) => genre.average_score !== null)
      .sort((a, b) => b.average_score! - a.average_score! || b.count - a.count)
      .map((genre) => ({
        key: String(genre.id),
        label: genre.name,
        value: genre.average_score!,
        hint: plural(genre.count, 'anime', 'animes'),
      })),
    10,
  );

/** Status da biblioteca em português ("Sem status" para as entradas sem status). */
export const statusBars = (stats: LibraryStats) =>
  bars(
    stats.statuses.map((status) => ({
      key: String(status.id ?? 'none'),
      label: statusLabel(status.name),
      value: status.count,
    })),
  );

/** A nota mais frequente (a maior, no empate), ou null sem notas. */
export function modeScore(stats: LibraryStats) {
  let best: { score: number; count: number } | null = null;
  for (const bucket of stats.score_histogram) {
    if (bucket.count > 0 && (!best || bucket.count >= best.count)) best = bucket;
  }
  return best?.score ?? null;
}
