import type { Anime, Franchise, WorkMetadata } from './types';
import type { CatalogKind } from './api';
import type { WorkView } from '../../types/work';

export function workTitle(work: Pick<WorkMetadata, 'title' | 'title_english'>) {
  return work.title_english?.trim() || work.title;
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
      year ? String(year) : '',
      episodes != null ? `${episodes} ${episodes === 1 ? 'episódio' : 'episódios'}` : '',
      studio?.name ?? '',
    ].filter(Boolean),
    genres: work.genres?.map((genre) => genre.name) ?? [],
    globalScore: work.score ?? work.score_average,
  };
}
