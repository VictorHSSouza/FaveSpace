import type { Character } from '../catalog/types';
import type { TierState } from '../tiers/types';
import type { ContentVisibility } from '../../types/shared';
import type { Review } from '../reviews/types';
export interface CharacterEntry extends TierState {
  id: number;
  user_id: number;
  character_id: number;
  character: Character;
  score: number | null;
  visibility: ContentVisibility;
  history_visibility?: ContentVisibility;
  reviews?: Review[];
  created_at: string;
  updated_at: string;
}
export interface CharacterFilters {
  q?: string;
  sort?: string;
  order?: 'asc' | 'desc';
  tier_id?: number;
  franchise_id?: number;
  score_min?: number;
  score_max?: number;
}
