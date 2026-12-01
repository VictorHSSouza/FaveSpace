import type { LibraryEntry } from '@/api/types';
import { formatDate, plural, statusLabel, workTitle } from './format';

/** Dados de apresentação de uma entrada da biblioteca, compartilhados pelos três modos. */
export function entryView(entry: LibraryEntry) {
  const review = entry.reviews?.find((item) => item.is_current) ?? entry.reviews?.[0];
  const seasons = entry.seasons?.length ?? 0;
  return {
    id: entry.id,
    title: workTitle(entry.franchise),
    image: entry.franchise.image,
    score: entry.score,
    tier: entry.tier?.name ?? null,
    status: entry.status?.status ?? null,
    favorite: entry.favorite || !!entry.viewer_favorited,
    review: review?.review ?? '',
    addedAt: formatDate(entry.created_at),
    /** Linha de metadados: status pessoal e temporadas acompanhadas. */
    meta: [
      statusLabel(entry.status?.status),
      seasons ? plural(seasons, 'temporada', 'temporadas') : '',
    ]
      .filter(Boolean)
      .join(' · '),
    to: { name: 'entry', params: { id: entry.id } },
  };
}

export type EntryView = ReturnType<typeof entryView>;
