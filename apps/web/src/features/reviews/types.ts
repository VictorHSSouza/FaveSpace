import type { Visibility, User } from '../../types/shared';

export type ReviewKind = 'franchise' | 'anime' | 'character';

export interface Review extends UserReviewState {
  id: number;
  kind?: ReviewKind;
  review: string;
  visibility: Visibility;
  review_publication_id: number;
  version_number: number;
  is_current: boolean;
  user?: User;
  created_at: string;
  comments_count?: number;
  likes_count?: number;
  shares_count?: number;
  can_share?: boolean;
}

export interface UserReviewState {
  viewer_liked?: boolean;
  viewer_shared?: boolean;
  viewer_favorited?: boolean;
  favorite_id?: number | null;
}

export interface Comment extends UserReviewState {
  id: number;
  parent_id: number | null;
  body: string;
  contains_spoilers: boolean;
  user?: User;
  created_at: string;
}
