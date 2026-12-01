import type { Anime, Franchise } from '@/api/types';

/** Nota com uma casa decimal ("10.0", "8.5"). */
export function formatScore(score: number | string | null | undefined) {
  if (score === null || score === undefined || score === '') return '—';
  const value = Number(score);
  return Number.isFinite(value) ? value.toFixed(1) : '—';
}

const STATUS_LABELS: Record<string, string> = {
  Watching: 'Assistindo',
  Completed: 'Completo',
  'Plan to Watch': 'Quero assistir',
  Dropped: 'Abandonado',
  'On Hold': 'Em pausa',
};

export const statusLabel = (status?: string | null) =>
  status ? (STATUS_LABELS[status] ?? status) : 'Sem status';

/** Cor do texto do status (Completo em verde, como no protótipo). */
export function statusText(status?: string | null) {
  const tones: Record<string, string> = {
    Watching: 'text-sky-700 dark:text-sky-400',
    Completed: 'text-green-700 dark:text-green-400',
    'Plan to Watch': 'text-violet-700 dark:text-violet-400',
    Dropped: 'text-red-700 dark:text-red-400',
    'On Hold': 'text-amber-700 dark:text-amber-400',
  };
  return (status && tones[status]) || 'text-muted';
}

/** Classe da bolinha de status. */
export function statusTone(status?: string | null) {
  const tones: Record<string, string> = {
    Watching: 'bg-sky-500',
    Completed: 'bg-green-500',
    'Plan to Watch': 'bg-violet-500',
    Dropped: 'bg-red-500',
    'On Hold': 'bg-amber-500',
  };
  return (status && tones[status]) || 'bg-gray-400';
}

const TIER_TONES: Record<string, string> = {
  S: 'text-red-600 dark:text-red-400',
  A: 'text-orange-600 dark:text-orange-400',
  B: 'text-yellow-600 dark:text-yellow-400',
  C: 'text-green-600 dark:text-green-400',
  D: 'text-blue-600 dark:text-blue-400',
  E: 'text-purple-600 dark:text-purple-400',
  F: 'text-gray-500 dark:text-gray-400',
};

export const tierTone = (tier?: string | null) =>
  (tier && TIER_TONES[tier.toUpperCase()]) || 'text-muted';

const SEASONS: Record<string, string> = {
  WINTER: 'Inverno',
  SPRING: 'Primavera',
  SUMMER: 'Verão',
  FALL: 'Outono',
};

export const seasonLabel = (season?: string | null, year?: number | null) =>
  [season ? (SEASONS[season.toUpperCase()] ?? season) : '', year ?? '']
    .filter(Boolean)
    .join(' de ');

export const workTitle = (work: Pick<Franchise | Anime, 'title' | 'title_english'>) =>
  work.title_english?.trim() || work.title;

export function yearRange(start?: number | null, end?: number | null) {
  if (!start) return '';
  return end && end !== start ? `${start}–${end}` : String(start);
}

export const plural = (count: number, one: string, many: string) =>
  `${count} ${count === 1 ? one : many}`;

export function formatDate(value?: string | null, style: 'short' | 'long' = 'short') {
  if (!value) return '';
  const date = new Date(value);
  if (Number.isNaN(date.getTime())) return '';
  return new Intl.DateTimeFormat(
    'pt-BR',
    style === 'long'
      ? { dateStyle: 'long' }
      : { day: '2-digit', month: '2-digit', year: 'numeric' },
  ).format(date);
}

/** Aceita apenas URLs http(s) vindas da API. */
/**
 * Imagens genéricas que os provedores devolvem quando o anime não tem capa
 * ("NO IMAGE" do AniList, interrogação/ícone do MyAnimeList). Tratadas como "sem capa",
 * elas dão lugar ao fallback com as iniciais.
 */
const PLACEHOLDER_IMAGES = [
  /anilistcdn\/.*\/default\.(jpe?g|png)$/i,
  /myanimelist\.net\/.*(questionmark|apple-touch-icon)/i,
];

export function safeImage(url?: string | null) {
  if (!url) return undefined;
  try {
    const parsed = new URL(url, window.location.origin);
    if (parsed.protocol !== 'https:' && parsed.protocol !== 'http:') return undefined;
    return PLACEHOLDER_IMAGES.some((pattern) => pattern.test(parsed.href))
      ? undefined
      : parsed.href;
  } catch {
    return undefined;
  }
}

export const initials = (name: string) =>
  name
    .split(/\s+/)
    .filter(Boolean)
    .slice(0, 2)
    .map((part) => part[0]?.toUpperCase())
    .join('') || '?';

export const pad = (value: number) => String(value).padStart(2, '0');
