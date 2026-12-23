import type {
  Anime,
  CatalogDescription,
  Character,
  CharacterOrigin,
  Franchise,
  Quote,
  Visibility,
} from '@/api/types';

/** Nota com uma casa decimal e vírgula ("10,0", "8,5"). */
export function formatScore(score: number | string | null | undefined) {
  if (score === null || score === undefined || score === '') return '—';
  const value = Number(score);
  return Number.isFinite(value) ? value.toFixed(1).replace('.', ',') : '—';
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

/**
 * Paleta dos tiers (a mesma da API, `TierService::COLORS`): classe do texto na interface e cor da
 * imagem de compartilhamento. Um tier sem cor escolhida usa a da posição na escala: na padrão,
 * S…F ficam com as cores de sempre; do sétimo tier em diante, cinza.
 */
export const TIER_PALETTE = {
  red: { label: 'Vermelho', text: 'text-red-600 dark:text-red-400', hex: '#f87171' },
  orange: { label: 'Laranja', text: 'text-orange-600 dark:text-orange-400', hex: '#fb923c' },
  yellow: { label: 'Amarelo', text: 'text-yellow-600 dark:text-yellow-400', hex: '#facc15' },
  lime: { label: 'Lima', text: 'text-lime-600 dark:text-lime-400', hex: '#a3e635' },
  green: { label: 'Verde', text: 'text-green-600 dark:text-green-400', hex: '#4ade80' },
  teal: { label: 'Turquesa', text: 'text-teal-600 dark:text-teal-400', hex: '#2dd4bf' },
  blue: { label: 'Azul', text: 'text-blue-600 dark:text-blue-400', hex: '#60a5fa' },
  purple: { label: 'Roxo', text: 'text-purple-600 dark:text-purple-400', hex: '#c084fc' },
  fuchsia: { label: 'Fúcsia', text: 'text-fuchsia-600 dark:text-fuchsia-400', hex: '#e879f9' },
  pink: { label: 'Rosa', text: 'text-pink-600 dark:text-pink-400', hex: '#f472b6' },
  gray: { label: 'Cinza', text: 'text-gray-500 dark:text-gray-400', hex: '#9ca3af' },
} as const;
export type TierColor = keyof typeof TIER_PALETTE;
/** Cor própria escolhida pela pessoa, no formato `#rrggbb`. */
export type CustomTierColor = `#${string}`;

export const isCustomColor = (color?: string | null): color is CustomTierColor =>
  !!color && /^#[0-9a-f]{6}$/i.test(color);

/** Cores automáticas na ordem da paleta; o último tier da escala é sempre cinza. */
const BY_POSITION = Object.keys(TIER_PALETTE).filter((key) => key !== 'gray') as TierColor[];

/**
 * Cor do tier: a escolhida, ou a da posição (0 = o mais alto) seguindo a paleta; o último da
 * escala (`last`) e os que passam das cores disponíveis ficam cinza. `null` sem posição nem cor.
 */
export function tierColor(
  rank?: number | null,
  color?: string | null,
  last = false,
): TierColor | null {
  if (color && color in TIER_PALETTE) return color as TierColor;
  if (rank == null || rank < 0) return null;
  return last ? 'gray' : (BY_POSITION[rank] ?? 'gray');
}

/** Hex da cor do tier: a própria, a da paleta ou a da posição (cinza sem nenhuma). */
export function tierHex(rank?: number | null, color?: string | null, last = false): string {
  if (isCustomColor(color)) return color;
  return TIER_PALETTE[tierColor(rank, color, last) ?? 'gray'].hex;
}

/** O último tier da escala é o que começa em 0 (a API garante que há exatamente um). */
export const isLastTier = (tier: { minimum_score?: number | string | null }) =>
  tier.minimum_score != null && Number(tier.minimum_score) === 0;

/** Preto ou branco, o que dá mais leitura sobre a cor `hex` (luminância relativa, WCAG). */
export function readableInk(hex: string): '#000000' | '#ffffff' {
  const [r, g, b] = [1, 3, 5].map((start) => {
    const channel = parseInt(hex.slice(start, start + 2), 16) / 255;
    return channel <= 0.04045 ? channel / 12.92 : ((channel + 0.055) / 1.055) ** 2.4;
  });
  const luminance = 0.2126 * r + 0.7152 * g + 0.0722 * b;
  // Contraste com preto: (L + 0.05) / 0.05; com branco: 1.05 / (L + 0.05). Iguais em L ≈ 0.179.
  return luminance > 0.179 ? '#000000' : '#ffffff';
}

export const tierTone = (rank?: number | null, color?: string | null, last = false) => {
  const key = tierColor(rank, color, last);
  return key ? TIER_PALETTE[key].text : 'text-muted';
};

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

/** Nome da obra de origem do personagem ("" quando a API não sabe). */
export const originTitle = (character: CharacterOrigin) =>
  character.origin_title_english?.trim() || character.origin_title || '';

/** Linha de baixo de um personagem na busca: "conhecido como Charizard · Pocket Monsters". */
export const characterSubtitle = (
  character: CharacterOrigin & Pick<Character, 'matched_nickname' | 'name_kanji'>,
) =>
  [
    character.matched_nickname ? `conhecido como ${character.matched_nickname}` : '',
    originTitle(character) || (character.matched_nickname ? '' : character.name_kanji || ''),
  ]
    .filter(Boolean)
    .join(' · ');

/** Dia de uma estreia: "hoje", "amanhã" ou "sáb., 9 jan." (data "AAAA-MM-DD", sem fuso). */
export function premiereDay(value: string, now = new Date()) {
  const [year, month, day] = value.slice(0, 10).split('-').map(Number);
  const date = new Date(year!, month! - 1, day!);
  const today = new Date(now.getFullYear(), now.getMonth(), now.getDate());
  const days = Math.round((date.getTime() - today.getTime()) / 86_400_000);
  if (days === 0) return 'hoje';
  if (days === 1) return 'amanhã';
  return new Intl.DateTimeFormat('pt-BR', { weekday: 'short', day: 'numeric', month: 'short' })
    .format(date)
    .replace(/(?<=\d) de /, ' ');
}

export function yearRange(start?: number | null, end?: number | null) {
  if (!start) return '';
  return end && end !== start ? `${start}–${end}` : String(start);
}

export const plural = (count: number, one: string, many: string) =>
  `${count} ${count === 1 ? one : many}`;

export function formatDate(value?: string | null, style: 'short' | 'long' = 'short') {
  if (!value) return '';
  // "2024-03-01" sem hora é um dia do calendário: lido como UTC, viraria 29/02 no Brasil.
  const day = /^(\d{4})-(\d{2})-(\d{2})$/.exec(value);
  const date = day ? new Date(Number(day[1]), Number(day[2]) - 1, Number(day[3])) : new Date(value);
  if (Number.isNaN(date.getTime())) return '';
  return new Intl.DateTimeFormat(
    'pt-BR',
    style === 'long'
      ? { dateStyle: 'long' }
      : { day: '2-digit', month: '2-digit', year: 'numeric' },
  ).format(date);
}

/** "há 5 min", "há 2 dias"…; datas com mais de um mês viram data curta. */
export function timeAgo(value?: string | null, now = Date.now()) {
  if (!value) return '';
  const date = new Date(value).getTime();
  if (Number.isNaN(date)) return '';
  const seconds = Math.round((date - now) / 1000);
  const units: [Intl.RelativeTimeFormatUnit, number][] = [
    ['day', 86400],
    ['hour', 3600],
    ['minute', 60],
  ];
  if (Math.abs(seconds) >= 30 * 86400) return formatDate(value);
  const format = new Intl.RelativeTimeFormat('pt-BR', { numeric: 'auto' });
  for (const [unit, size] of units)
    if (Math.abs(seconds) >= size) return format.format(Math.round(seconds / size), unit);
  return 'agora';
}

const PROVIDER_NAMES: Record<string, string> = {
  anilist: 'AniList',
  jikan: 'MyAnimeList',
  mal: 'MyAnimeList',
  tmdb: 'TMDB',
};

/**
 * Selo de origem de uma descrição do catálogo: de onde veio o texto e, quando há, o crédito
 * da fonte original (ex.: "(Source: Crunchyroll)" do provedor).
 */
export function descriptionBadge(description: CatalogDescription) {
  const credit = description.source_credit;
  if (description.origin === 'provider') {
    const provider = PROVIDER_NAMES[description.provider ?? ''] ?? 'catálogo';
    return [
      description.language === 'en' ? 'Original em inglês' : 'Texto do catálogo',
      `Fonte: ${provider}`,
      credit ? `Crédito: ${credit}` : '',
    ]
      .filter(Boolean)
      .join(' · ');
  }
  const base =
    description.origin === 'machine'
      ? 'Tradução automática'
      : description.origin === 'community'
        ? `Sugerida por ${description.author?.name ?? 'um membro'}`
        : 'Texto do FaveSpace';
  return credit ? `${base} · Fonte original: ${credit}` : base;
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

/** Endereço da capa maior de um anime no AniList (a guardada tem 230 px de largura; a maior, 460). */
export const largeCover = (url: string) =>
  url.replace('/anilistcdn/media/anime/cover/medium/', '/anilistcdn/media/anime/cover/large/');

export const initials = (name: string) =>
  name
    .split(/\s+/)
    .filter(Boolean)
    .slice(0, 2)
    .map((part) => part[0]?.toUpperCase())
    .join('') || '?';

export const pad = (value: number) => String(value).padStart(2, '0');

/** Nome e explicação de cada audiência, do mais aberto ao mais fechado. */
export const audiences: Record<Visibility, { label: string; hint: string }> = {
  public: { label: 'Todo mundo', hint: 'Qualquer pessoa que abrir seu perfil.' },
  followers: { label: 'Seguidores', hint: 'Só quem você aprovou para seguir você.' },
  friends: { label: 'Amigos', hint: 'Quem segue você e é seguido de volta.' },
  close_friends: {
    label: 'Amigos próximos',
    hint: 'Só quem está na sua lista de amigos próximos.',
  },
  private: { label: 'Só eu', hint: 'Ninguém além de você vê.' },
};

/** Uma frase para a porcentagem de compatibilidade de gosto. */
export function compatibilityLabel(percent: number) {
  if (percent >= 85) return 'Gostos quase idênticos';
  if (percent >= 70) return 'Combinam bastante';
  if (percent >= 55) return 'Algumas afinidades';
  return 'Gostos bem diferentes';
}

/** Citação sem autor veio da curadoria (seeder ou moderação): o crédito é do próprio FaveSpace. */
export const quoteAuthor = (quote: Pick<Quote, 'submitter'>) =>
  quote.submitter?.name ?? 'FaveSpace';

/** Notas do provedor podem vir de 0 a 100 (AniList); as telas usam a escala 0–10. */
export const tenScale = (score?: number | null) =>
  score == null ? null : score > 10 ? Math.round(score) / 10 : score;
