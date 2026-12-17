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

const isoDay = (date: Date) =>
  [
    date.getFullYear(),
    String(date.getMonth() + 1).padStart(2, '0'),
    String(date.getDate()).padStart(2, '0'),
  ].join('-');

/** Segunda-feira da semana de `today`, `weeks` semanas antes ou depois ("AAAA-MM-DD"). */
export function weekStart(weeks = 0, today = new Date()) {
  const monday = new Date(today.getFullYear(), today.getMonth(), today.getDate());
  monday.setDate(monday.getDate() - ((monday.getDay() + 6) % 7) + weeks * 7);
  return isoDay(monday);
}

/** A segunda-feira `weeks` semanas antes ou depois de `start` ("AAAA-MM-DD"). */
export function shiftWeek(start: string, weeks: number) {
  const [year, month, date] = start.split('-').map(Number);
  return isoDay(new Date(year!, month! - 1, date! + weeks * 7));
}

/** "7 a 13 de dezembro", "29 de dezembro a 4 de janeiro" (dias "AAAA-MM-DD", sem hora). */
export function weekRange(start: string, end: string) {
  const day = (value: string) => {
    const [year, month, date] = value.split('-').map(Number);
    return new Date(year!, month! - 1, date!);
  };
  const [from, to] = [day(start), day(end)];
  const format = (date: Date, options: Intl.DateTimeFormatOptions) =>
    new Intl.DateTimeFormat('pt-BR', options).format(date);
  if (from.getMonth() === to.getMonth())
    return `${from.getDate()} a ${format(to, { day: 'numeric', month: 'long' })}`;
  return `${format(from, { day: 'numeric', month: 'long' })} a ${format(to, { day: 'numeric', month: 'long' })}`;
}

/** "14 horas", ou "≈ 3 dias" a partir de 48 horas. */
export function timeText(hours: number) {
  if (hours >= 48) return `≈ ${Math.round(hours / 24)} dias`;
  return plural(hours, 'hora', 'horas');
}

/** A retrospectiva de um ano abre em 15 de dezembro. */
const OPENS_ON = 15;

/**
 * Ano da retrospectiva que o banner da Home anuncia: a do ano corrente de 15 a 31 de dezembro,
 * a do ano anterior de 1º a 15 de janeiro e nenhuma no resto do ano.
 */
export function bannerYear(now = new Date()) {
  if (now.getMonth() === 11 && now.getDate() >= OPENS_ON) return now.getFullYear();
  if (now.getMonth() === 0 && now.getDate() <= 15) return now.getFullYear() - 1;
  return null;
}

/**
 * Anos com retrospectiva para mostrar, do mais novo ao mais velho: os que a pessoa teve animes
 * (`years`, da API), sem o ano corrente antes de 15 de dezembro, quando ele ainda está no meio.
 */
export function recapYears(years: number[], now = new Date()) {
  const current = now.getFullYear();
  const open = now.getMonth() === 11 && now.getDate() >= OPENS_ON;
  return years.filter((year) => year < current || (year === current && open));
}
