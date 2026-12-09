import type { Anime, FranchiseRelation, RelatedFranchise } from '@/api/types';
import { plural } from '@/lib/format';

/**
 * Conteúdos de uma franquia separados pelo tipo, na mesma ordem da escolha do anime principal
 * na API (`FranchiseService::REPRESENTATIVE_TYPE_GROUPS`): séries, filmes, OVAs e especiais, e
 * o resto (clipes, comerciais e sem tipo), que fica recolhido.
 */
export type SeasonGroupKey = 'series' | 'movies' | 'extras' | 'others';

const GROUPS: { key: SeasonGroupKey; label: string; one: string; many: string; types: string[] }[] =
  [
    {
      key: 'series',
      label: 'Temporadas',
      one: 'temporada',
      many: 'temporadas',
      types: ['TV', 'TV_SHORT', 'ONA'],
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
  if (seasonGroupOf(value) === 'series') return 'a temporada';
  return { MOVIE: 'o filme', OVA: 'o OVA', SPECIAL: 'o especial' }[value] ?? '';
}

export const seasonGroupOf = (type?: string | null): SeasonGroupKey =>
  GROUPS.find((group) => group.types.includes((type ?? '').toUpperCase()))?.key ?? 'others';

export interface SeasonGroup<T> {
  key: SeasonGroupKey;
  label: string;
  items: T[];
  /** Começa recolhido: só "Outros", que junta clipes e comerciais. */
  collapsed: boolean;
}

/** Agrupa mantendo a ordem recebida (a API já manda pela estreia); grupos vazios saem. */
export function groupSeasons<T>(items: T[], animeOf: (item: T) => Pick<Anime, 'type'>) {
  return GROUPS.map((group): SeasonGroup<T> => ({
    key: group.key,
    label: group.label,
    items: items.filter((item) => seasonGroupOf(animeOf(item).type) === group.key),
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
