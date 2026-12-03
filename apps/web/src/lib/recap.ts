import type { Recap } from '@/api/types';
import { plural } from './format';

export const MONTHS = [
  'jan',
  'fev',
  'mar',
  'abr',
  'mai',
  'jun',
  'jul',
  'ago',
  'set',
  'out',
  'nov',
  'dez',
];
export const MONTH_NAMES = [
  'janeiro',
  'fevereiro',
  'março',
  'abril',
  'maio',
  'junho',
  'julho',
  'agosto',
  'setembro',
  'outubro',
  'novembro',
  'dezembro',
];

export type RecapSlide =
  | 'intro'
  | 'completed'
  | 'time'
  | 'genres'
  | 'top'
  | 'character'
  | 'activity'
  | 'following'
  | 'summary';

/** Tem algo para contar? Sem nada no ano, a página mostra um convite em vez dos slides. */
export const hasRecap = (recap: Recap) =>
  recap.completed_count > 0 ||
  recap.started_count > 0 ||
  recap.reviews_count > 0 ||
  recap.challenges.length > 0 ||
  recap.top_character !== null;

/** Os slides, na ordem, pulando os que ficariam vazios. */
export function recapSlides(recap: Recap): RecapSlide[] {
  const slides: RecapSlide[] = ['intro', 'completed'];
  if (recap.episodes > 0) slides.push('time');
  if (recap.top_genres.length) slides.push('genres');
  if (recap.top_animes.length) slides.push('top');
  if (recap.top_character) slides.push('character');
  if (recap.reviews_count > 0 || recap.challenges.length) slides.push('activity');
  if (recap.following && recap.completed_count > 0) slides.push('following');
  slides.push('summary');
  return slides;
}

/** O mês com mais animes concluídos (o primeiro, se empatar); `null` se nenhum. */
export function peakMonth(months: number[]) {
  const max = Math.max(0, ...months);
  return max > 0 ? months.indexOf(max) : null;
}

/** "14 horas", ou "≈ 3 dias" a partir de 48 horas. */
export function timeText(hours: number) {
  if (hours >= 48) return `≈ ${Math.round(hours / 24)} dias`;
  return plural(hours, 'hora', 'horas');
}

/**
 * Ano da retrospectiva que o banner da Home anuncia: a do ano corrente em dezembro, a do ano
 * anterior em janeiro e nenhuma no resto do ano.
 */
export function bannerYear(now = new Date()) {
  if (now.getMonth() === 11) return now.getFullYear();
  if (now.getMonth() === 0) return now.getFullYear() - 1;
  return null;
}

/** Anos que dá para escolher: do atual até `first`, do mais novo ao mais velho. */
export const recapYears = (now = new Date(), first = 2020) =>
  Array.from({ length: now.getFullYear() - first + 1 }, (_, index) => now.getFullYear() - index);
