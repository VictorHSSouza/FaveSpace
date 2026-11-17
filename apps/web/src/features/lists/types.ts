import type { Visibility, User, FavoriteState } from '../../types/shared';
import type { Anime, Franchise } from '../catalog/types';
import type { Review } from '../reviews/types';

export interface Status {
  id: number;
  status: string;
}

export interface ScoreRecord {
  id: number;
  score: number;
  created_at: string;
}

export interface SeasonEntry {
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

export interface ListEntry extends FavoriteState {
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
}
