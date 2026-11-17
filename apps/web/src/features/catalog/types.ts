import type { FavoriteState } from '../../types/shared';

export interface Anime extends FavoriteState {
  id: number;
  franchise_id: number;
  title: string;
  title_english?: string | null;
  synopsis?: string | null;
  image?: string | null;
  images?: { type: string; url: string }[];
  type?: string;
  episodes?: number | null;
  score?: number | null;
  genres?: { id: number; name: string }[];
  related_animes?: Anime[];
}

export interface Franchise extends FavoriteState {
  id: number;
  title: string;
  title_english?: string | null;
  image?: string | null;
  synopsis?: string | null;
  score_average?: number | null;
  seasons_count?: number;
  seasons?: Anime[];
}
