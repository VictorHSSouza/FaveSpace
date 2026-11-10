export interface User {
  id: number;
  name: string;
  email?: string;
  email_verified_at?: string | null;
  username: string | null;
  bio: string | null;
  avatar: string | null;
  followers_count?: number;
  following_count?: number;
  viewer_follows?: boolean;
  permissions?: string[];
}
export interface Page<T> {
  data: T[];
  meta: { current_page: number; last_page: number; total: number; per_page: number };
}
export interface FavoriteState {
  favorites_count?: number;
  viewer_favorited?: boolean;
}
export interface Anime extends FavoriteState {
  id: number;
  franchise_id: number;
  title: string;
  title_english?: string | null;
  title_japanese?: string | null;
  synopsis?: string | null;
  image: string | null;
  images?: { type: string; url: string }[];
  type?: string;
  episodes?: number | null;
  score?: number | null;
  status?: string;
  season_year?: number;
  genres?: { id: number; name: string }[];
  relations?: { type: string; anime: Anime }[];
}
export interface Franchise extends FavoriteState {
  id: number;
  title: string;
  title_english: string | null;
  synopsis: string | null;
  image: string | null;
  score_average: number | null;
  seasons_count: number;
  episodes_total: number;
  seasons?: Anime[];
  genres?: { id: number; name: string }[];
}
export type ReviewKind = 'franchise' | 'anime';
export interface Review {
  id: number;
  kind?: ReviewKind;
  review: string;
  is_public: boolean;
  user?: User;
  created_at: string;
  comments_count: number;
  likes_count: number;
  shares_count: number;
  viewer_liked?: boolean;
  viewer_shared?: boolean;
  viewer_favorited?: boolean;
  favorite_id?: number | null;
}
export interface Status {
  id: number;
  status: string;
}
export interface SeasonEntry {
  updated_at?: string;
  id: number;
  anime_id: number;
  anime: Anime;
  progress: number | null;
  status_id: number | null;
  score: number | null;
  reviews?: Review[];
}
export interface ListEntry extends FavoriteState {
  id: number;
  user_id: number;
  franchise_id: number;
  franchise: { id: number; title: string; image: string | null };
  status_id: number | null;
  status?: Status | null;
  progress: number | null;
  score: number | null;
  score_manual: boolean;
  favorite: boolean;
  is_public: boolean;
  reviews?: Review[];
  seasons?: SeasonEntry[];
}
export interface FeedItem extends FavoriteState {
  id: number;
  type: string;
  user: User;
  franchise: { id: number; title: string; image: string | null };
  status: Status | null;
  score: number | null;
  progress: number | null;
  review: string | null;
  review_id: number | null;
  review_kind: ReviewKind | null;
  updated_at: string;
}
export interface Comment {
  id: number;
  parent_id: number | null;
  body: string;
  contains_spoilers: boolean;
  user: User;
  created_at: string;
  viewer_favorited?: boolean;
}
export interface CatalogFavorite {
  id: number;
  type: 'anime' | 'franchise' | 'list';
  folder_id: number | null;
  target: { id: number; title: string; image: string | null };
}
export interface SavedText {
  id: number;
  type: 'franchise_review' | 'anime_review' | 'comment';
  target: {
    id: number;
    text: string;
    contains_spoilers: boolean;
    review_kind?: ReviewKind;
    review_id?: number;
  };
}
export interface Folder {
  id: number;
  name: string;
  favorites_count: number;
}
export interface SocialNotification {
  id: string;
  read_at: string | null;
  created_at: string;
  data: {
    actor_id?: number;
    review_kind?: ReviewKind;
    review_id?: number;
    franchise_list_id?: number;
    catalog_list_id?: number;
    action?: string;
    type?: string;
  };
}
export interface Report {
  id: number;
  status: string;
  reason: string;
  target_type: string;
  target_id: number;
  target?: { review?: string; body?: string } | null;
}
export interface ModerationEvent {
  id: number;
  action: string;
  reason: string;
  created_at: string;
}
