import type { FavoriteState } from '../../types/shared';

export interface WorkMetadata {
  title: string;
  title_english?: string | null;
  image?: string | null;
  images?: { type: string; url: string }[];
  synopsis?: string | null;
  type?: string | null;
  episodes?: number | null;
  episodes_total?: number | null;
  season_year?: number | null;
  year_start?: number | null;
  year_end?: number | null;
  start_date?: string | null;
  end_date?: string | null;
  season?: string | null;
  status?: string | null;
  score?: number | null;
  score_average?: number | null;
  genres?: { id: number; name: string }[];
  studios?: { id: number; name: string; is_main?: boolean }[];
}

export interface Anime extends FavoriteState, WorkMetadata {
  id: number;
  franchise_id: number;
  related_animes?: Anime[];
}

export interface Franchise extends FavoriteState, WorkMetadata {
  id: number;
  seasons_count?: number;
  seasons?: Anime[];
}

export interface Character {
  id: number;
  name: string;
  name_kanji?: string | null;
  about?: string | null;
  image?: string | null;
}
