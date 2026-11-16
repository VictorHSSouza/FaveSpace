export type ProfileVisibility = 'public' | 'private';
export type ContentVisibility = 'public' | 'followers' | 'friends' | 'close_friends' | 'private';
export type Visibility = ContentVisibility;
export type ReviewKind = 'franchise' | 'anime';
export interface User {
  id: number;
  name: string;
  username?: string | null;
  avatar?: string | null;
}
export interface SessionUser extends User {
  email: string;
  email_verified_at: string | null;
  permissions?: string[];
}
export interface Profile extends User {
  bio?: string | null;
  visibility?: ProfileVisibility;
  can_view_content: boolean;
  followers_count?: number;
  following_count?: number;
  viewer_follows: boolean;
  viewer_follow_requested?: boolean;
  follow_request_id?: number | null;
  follows_viewer: boolean;
  viewer_is_close_friend: boolean;
  viewer_close_friend_membership_id?: number | null;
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
  image?: string | null;
  synopsis?: string | null;
  score_average?: number | null;
  seasons_count?: number;
  seasons?: Anime[];
}
export interface Status {
  id: number;
  status: string;
}
export interface ScoreRecord {
  id: number;
  score: number;
  created_at: string;
}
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
export interface Comment extends UserReviewState {
  id: number;
  parent_id: number | null;
  body: string;
  contains_spoilers: boolean;
  user?: User;
  created_at: string;
}
export interface Membership {
  id: number;
  owner_id: number;
  member_id: number;
  accepted_at: string | null;
  owner?: User;
  member?: User;
}
export interface FollowState {
  status: 'following' | 'requested';
  follow_request_id: number | null;
}
export interface FollowRequest {
  id: number;
  requester_id: number;
  target_id: number;
  requester: User;
  target: User;
  created_at: string;
}
export interface Folder {
  id: number;
  name: string;
  favorites_count: number;
}
export interface CatalogFavorite {
  id: number;
  type: 'anime' | 'franchise' | 'list';
  folder_id: number | null;
  target: { id: number; title: string; image?: string | null } | null;
}
export interface SavedText {
  id: number;
  type: 'franchise_review' | 'anime_review' | 'comment';
  target: { id: number; text: string; contains_spoilers: boolean } | null;
}
export interface SocialNotification {
  id: string;
  read_at: string | null;
  created_at: string;
  data: {
    action?: string;
    type?: string;
    actor_id?: number;
    follow_request_id?: number;
    follow_id?: number;
    membership_id?: number;
    review_kind?: ReviewKind;
    review_id?: number;
    franchise_list_id?: number;
    catalog_list_id?: number;
  };
}
export interface Report {
  id: number;
  status: string;
  reason: string;
  original_target_type?: string;
  original_target_id?: number;
}
export interface ModerationEvent {
  id: number;
  action: string;
  reason: string;
  created_at: string;
}
