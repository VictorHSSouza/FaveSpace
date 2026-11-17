import type { User, FavoriteState } from '../../types/shared';
import type { Franchise } from '../catalog/types';
import type { Status } from '../lists/types';
import type { Review } from '../reviews/types';

export interface FeedItem extends FavoriteState {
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
