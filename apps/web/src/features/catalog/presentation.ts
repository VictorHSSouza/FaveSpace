import type { Anime, Franchise, WorkMetadata } from './types';
import type { CatalogKind } from './api';
import type { WorkView } from '../../types/work';

export function workTitle(work: Pick<WorkMetadata, 'title' | 'title_english'>) {
  return work.title_english?.trim() || work.title;
}
function calendarDate(value?: string | null) {
  if (!value) return undefined;
  const date = new Date(value);
  return Number.isNaN(date.getTime())
    ? undefined
    : new Intl.DateTimeFormat('pt-BR', { dateStyle: 'medium', timeZone: 'UTC' }).format(date);
}
export function workView(work: Anime | Franchise, kind: CatalogKind): WorkView {
  const title = workTitle(work);
  const year =
    work.season_year ??
    work.year_start ??
    (work.start_date ? Number(work.start_date.slice(0, 4)) : undefined);
  const episodes = work.episodes_total ?? work.episodes;
  const studio = work.studios?.find((item) => item.is_main) ?? work.studios?.[0];
  return {
    id: work.id,
    kind,
    title,
    originalTitle:
      work.title.trim().toLocaleLowerCase() !== title.trim().toLocaleLowerCase()
        ? work.title
        : undefined,
    image: work.image || work.images?.[0]?.url,
    synopsis: work.synopsis,
    metadata: [
      year
        ? work.year_end && work.year_end !== year
          ? `${year}–${work.year_end}`
          : String(year)
        : '',
      episodes != null ? `${episodes} ${episodes === 1 ? 'episódio' : 'episódios'}` : '',
      studio?.name ?? '',
    ].filter(Boolean),
    information: [
      { label: 'Formato', value: work.type },
      { label: 'Status no catálogo', value: work.status },
      { label: 'Estreia', value: calendarDate(work.start_date) },
      { label: 'Término', value: calendarDate(work.end_date) },
      { label: 'Temporada', value: work.season },
      { label: 'Estúdios', value: work.studios?.map((item) => item.name).join(', ') },
    ].filter((item): item is { label: string; value: string } => !!item.value),
    genres: work.genres?.map((genre) => genre.name) ?? [],
    globalScore: work.score ?? work.score_average,
  };
}
