import type { User, FavoriteState } from '../../types/shared';
import type { Franchise } from '../catalog/types';
import type { Status } from '../lists/types';
import type { Review } from '../reviews/types';

export interface FranchiseFeedItem extends FavoriteState {
  id: number;
  type: 'franchise_list_update';
  user: User;
  franchise: Franchise;
  status?: Status | null;
  progress: number | null;
  score: number | null;
  review: string | null;
  review_id: number | null;
  current_review?: Review | null;
  updated_at: string;
}

export interface CharacterFeedItem {
  id: number;
  type: 'character_review_update';
  user: User;
  character: import('../catalog/types').Character;
  score: number | null;
  review: string | null;
  review_id: number | null;
  current_review?: Review | null;
  updated_at: string;
}
export type FeedItem = FranchiseFeedItem | CharacterFeedItem;
