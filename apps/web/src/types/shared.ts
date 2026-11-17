export type ProfileVisibility = 'public' | 'private';

export type ContentVisibility = 'public' | 'followers' | 'friends' | 'close_friends' | 'private';

export type Visibility = ContentVisibility;

export interface User {
  id: number;
  name: string;
  username?: string | null;
  avatar?: string | null;
}

export interface Page<T> {
  data: T[];
  meta: { current_page: number; last_page: number; total: number; per_page: number };
}

export interface FavoriteState {
  favorites_count?: number;
  viewer_favorited?: boolean;
}
