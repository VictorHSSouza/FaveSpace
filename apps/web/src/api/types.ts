/** Contratos da API (apps/api/app/Http/Resources). */

export interface Page<T> {
  data: T[];
  meta: { current_page: number; last_page: number; total: number; per_page: number };
}

export type Visibility = 'public' | 'followers' | 'friends' | 'close_friends' | 'private';

export interface User {
  id: number;
  name: string;
  username?: string | null;
  avatar?: string | null;
  email: string;
  email_verified_at: string | null;
}

export interface Named {
  id: number;
  name: string;
}

export interface Studio extends Named {
  is_main?: boolean;
}

export interface Anime {
  id: number;
  franchise_id: number;
  title: string;
  title_english?: string | null;
  title_japanese?: string | null;
  type?: string | null;
  episodes?: number | null;
  status?: string | null;
  score?: number | null;
  synopsis?: string | null;
  season?: string | null;
  season_year?: number | null;
  start_date?: string | null;
  image?: string | null;
  genres?: Named[];
  studios?: Studio[];
}

export interface Franchise {
  id: number;
  title: string;
  title_english?: string | null;
  title_japanese?: string | null;
  synopsis?: string | null;
  image?: string | null;
  seasons_count?: number | null;
  episodes_total?: number | null;
  score_average?: number | null;
  year_start?: number | null;
  year_end?: number | null;
  genres?: Named[];
  studios?: Studio[];
  seasons?: Anime[];
  favorites_count?: number;
  viewer_favorited?: boolean;
}

export interface Tier {
  id: number;
  name: string;
  minimum_score: number;
  rank: number;
}

export interface TierSetting {
  id: number;
  revision: number;
  tiers: Tier[];
}

export interface ListStatus {
  id: number;
  status: string;
}

export interface Review {
  id: number;
  review: string;
  visibility: Visibility;
  version_number: number;
  is_current: boolean;
  likes_count?: number;
  comments_count?: number;
  created_at: string;
}

export interface SeasonEntry {
  id: number;
  anime_id: number;
  anime: Anime;
  status_id: number | null;
  status?: ListStatus | null;
  progress: number | null;
  score: number | null;
  tier?: Tier | null;
}

/** Entrada da biblioteca (FranchiseList). */
export interface LibraryEntry {
  id: number;
  user_id: number;
  franchise_id: number;
  franchise: Pick<Franchise, 'id' | 'title' | 'title_english' | 'image'>;
  status_id: number | null;
  status?: ListStatus | null;
  progress: number | null;
  score: number | null;
  favorite: boolean;
  visibility: Visibility;
  needs_review?: boolean;
  tier_id?: number | null;
  tier_mode?: 'automatic' | 'manual';
  tier?: Tier | null;
  reviews?: Review[];
  seasons?: SeasonEntry[];
  favorites_count?: number;
  viewer_favorited?: boolean;
  created_at: string;
  updated_at: string;
}

export interface Character {
  id: number;
  name: string;
  name_kanji?: string | null;
  about?: string | null;
  /** A API ainda não expõe imagem de personagens; o campo é opcional para o futuro. */
  image?: string | null;
  favourites?: number | null;
  role?: string | null;
}

export interface CharacterEntry {
  id: number;
  character_id: number;
  character: Character;
  score: number | null;
  tier?: Tier | null;
}

export interface Quote {
  id: number;
  text: string;
  language: string;
  is_spoiler: boolean;
  character: { id: number; name: string; name_kanji?: string | null };
}

export type LibrarySort = 'title' | 'status' | 'score' | 'created_at' | 'updated_at' | 'tier';

export interface LibraryQuery {
  q?: string;
  status_id?: number | 'none';
  score_min?: number;
  score_max?: number;
  sort?: LibrarySort;
  order?: 'asc' | 'desc';
}
