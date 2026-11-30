import type { TierState } from '../tiers/types';
import type { Visibility, User, FavoriteState } from '../../types/shared';
import type { Anime, Franchise } from '../catalog/types';
import type { Review } from '../reviews/types';

export interface Status {
  id: number;
  status: string;
}

export type ListSortField = 'title' | 'status' | 'score' | 'created_at' | 'updated_at' | 'tier';
export type SortOrder = 'asc' | 'desc';
export interface LibraryQuery {
  q?: string;
  status_id?: string;
  franchise_id?: number;
  score_min?: number;
  score_max?: number;
  sort: ListSortField;
  order: SortOrder;
}
export interface LibraryChoice<T extends string | number = string> {
  value: T;
  label: string;
}
export interface LibraryFilterOptions {
  statuses: LibraryChoice<number>[];
  visibilities: LibraryChoice<Visibility>[];
  list_sorts: LibraryChoice<ListSortField>[];
  season_sorts: LibraryChoice<ListSortField | 'progress'>[];
}

export interface ScoreRecord {
  id: number;
  score: number;
  created_at: string;
}

export interface SeasonEntry extends TierState {
  id: number;
  anime_id: number;
  anime: Anime;
  status_id: number | null;
  status?: Status | null;
  progress: number | null;
  score: number | null;
  reviews?: Review[];
  scores?: ScoreRecord[];
  history_visibility?: Visibility;
  review_publication_id?: number;
}

export interface ListEntry extends FavoriteState, TierState {
  id: number;
  user_id: number;
  franchise_id: number;
  franchise: Franchise;
  status_id: number | null;
  status?: Status | null;
  progress: number | null;
  score: number | null;
  score_manual: boolean;
  favorite: boolean;
  visibility: Visibility;
  history_visibility?: Visibility;
  review_publication_id?: number;
  needs_review?: boolean;
  reviews?: Review[];
  seasons?: SeasonEntry[];
  scores?: ScoreRecord[];
  user?: User;
  updated_at?: string;
  created_at?: string;
}
