import type { Anime, FranchiseRelation, RelatedFranchise } from '@/api/types';
import { formatDate, plural } from '@/lib/format';

/**
 * Conteúdos de uma franquia separados pelo tipo, na mesma ordem da escolha do anime principal
 * na API (`FranchiseService::REPRESENTATIVE_TYPE_GROUPS`): séries, filmes, OVAs e especiais, e
 * o resto (clipes, comerciais e sem tipo), que fica recolhido. As séries fora da linha principal
 * (`spin_off`, como Rock Lee em Naruto ou os curtas de Re:Zero) ficam logo depois das temporadas.
 * Um anime para a web de um episódio só não conta como série (como na API) e vai para OVAs e
 * especiais: é um curta ou uma história única, como MONSTERS em One Piece.
 */
export type SeasonGroupKey = 'series' | 'spinOffs' | 'movies' | 'extras' | 'others';

const SERIES_TYPES = ['TV', 'TV_SHORT', 'ONA'];

const GROUPS: { key: SeasonGroupKey; label: string; one: string; many: string; types: string[] }[] =
  [
    {
      key: 'series',
      label: 'Temporadas',
      one: 'temporada',
      many: 'temporadas',
      types: SERIES_TYPES,
    },
    {
      key: 'spinOffs',
      label: 'Spin-offs e curtas',
      one: 'spin-off ou curta',
      many: 'spin-offs e curtas',
      types: [],
    },
    { key: 'movies', label: 'Filmes', one: 'filme', many: 'filmes', types: ['MOVIE'] },
    {
      key: 'extras',
      label: 'OVAs e especiais',
      one: 'OVA ou especial',
      many: 'OVAs e especiais',
      types: ['OVA', 'SPECIAL'],
    },
    { key: 'others', label: 'Outros', one: 'outro', many: 'outros', types: [] },
  ];

const TYPE_LABELS: Record<string, string> = {
  TV: 'TV',
  TV_SHORT: 'TV curta',
  ONA: 'Web',
  MOVIE: 'Filme',
  OVA: 'OVA',
  SPECIAL: 'Especial',
  MUSIC: 'Clipe',
};

/** Nome curto do formato ("Filme", "Web"...), ou "" quando o catálogo não sabe. */
export const animeTypeLabel = (type?: string | null) =>
  type ? (TYPE_LABELS[type.toUpperCase()] ?? type) : '';

const RELATION_LABELS: Record<FranchiseRelation, string> = {
  prequel: 'Anterior',
  sequel: 'Continuação',
  related: 'Relacionada',
};

/** Como uma franquia relacionada se liga à aberta ("Anterior", "Continuação" ou "Relacionada"). */
export const relationLabel = (relation: FranchiseRelation) =>
  RELATION_LABELS[relation] ?? RELATION_LABELS.related;

/** Linha de apoio de uma franquia relacionada: formato do anime principal e ano. */
export const relatedMeta = (franchise: Pick<RelatedFranchise, 'type' | 'year'>) =>
  [animeTypeLabel(franchise.type), franchise.year ?? ''].filter(Boolean).join(' · ');

/** Como a parte aparece numa frase ("escreveu sobre o filme"), ou "" para clipes e sem tipo. */
export function seasonPhrase(type?: string | null) {
  const value = (type ?? '').toUpperCase();
  if (SERIES_TYPES.includes(value)) return 'a temporada';
  return { MOVIE: 'o filme', OVA: 'o OVA', SPECIAL: 'o especial' }[value] ?? '';
}

export function seasonGroupOf(
  anime: Pick<Anime, 'type' | 'spin_off' | 'episodes'>,
): SeasonGroupKey {
  const type = (anime.type ?? '').toUpperCase();
  if (type === 'ONA' && anime.episodes === 1) return 'extras';
  if (anime.spin_off && SERIES_TYPES.includes(type)) return 'spinOffs';
  return GROUPS.find((group) => group.types.includes(type))?.key ?? 'others';
}

export interface SeasonGroup<T> {
  key: SeasonGroupKey;
  label: string;
  items: T[];
  /** Começa recolhido: só "Outros", que junta clipes e comerciais. */
  collapsed: boolean;
}

/** Agrupa mantendo a ordem recebida (a API já manda pela estreia); grupos vazios saem. */
export function groupSeasons<T>(
  items: T[],
  animeOf: (item: T) => Pick<Anime, 'type' | 'spin_off' | 'episodes'>,
) {
  return GROUPS.map((group): SeasonGroup<T> => ({
    key: group.key,
    label: group.label,
    items: items.filter((item) => seasonGroupOf(animeOf(item)) === group.key),
    collapsed: group.key === 'others',
  })).filter((group) => group.items.length > 0);
}

/** "4 temporadas · 1 filme · 3 OVAs e especiais" (só os grupos que existem). */
export const seasonsSummary = (groups: SeasonGroup<unknown>[]) =>
  groups
    .map((group) => {
      const words = GROUPS.find((item) => item.key === group.key)!;
      return plural(group.items.length, words.one, words.many);
    })
    .join(' · ');

/**
 * Já estreou (como `Anime::releasedBy` na API): não está anunciada (`NOT_YET_RELEASED`) e a estreia
 * não é no futuro. Antes disso a temporada não aceita nota, resenha nem conclusão.
 */
export function hasPremiered(
  anime: Pick<Anime, 'status' | 'start_date'>,
  today = new Date().toISOString().slice(0, 10),
) {
  if ((anime.status ?? '').toUpperCase() === 'NOT_YET_RELEASED') return false;
  return !anime.start_date || anime.start_date.slice(0, 10) <= today;
}

/**
 * "Estreia em 16/01/2026", "Estreia em outubro de 2027" ou "Estreia em 2027", conforme o quanto
 * da data o catálogo conhece (ele grava "2027" como 2027-01-01). Sem precisão (animes importados
 * antes dela), o dia 1º é tratado como desconhecido, como no aviso de estreia da API.
 * Sem data: "Ainda não estreou".
 */
export function premiereLabel(anime: Pick<Anime, 'start_date' | 'start_date_precision'>) {
  const value = anime.start_date?.slice(0, 10);
  if (!value) return 'Ainda não estreou';
  const [year, month, day] = value.split('-').map(Number);
  const precision =
    anime.start_date_precision ?? (day !== 1 ? 'day' : month === 1 ? 'year' : 'month');
  if (precision === 'year') return `Estreia em ${year}`;
  if (precision === 'month') {
    const name = new Intl.DateTimeFormat('pt-BR', { month: 'long' }).format(
      new Date(year, month - 1, 1),
    );
    return `Estreia em ${name} de ${year}`;
  }
  return `Estreia em ${formatDate(value)}`;
}
