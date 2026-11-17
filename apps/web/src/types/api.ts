// Compatibility exports for existing integrations. New code imports from the owning feature.
export type {
  ProfileVisibility,
  ContentVisibility,
  Visibility,
  User,
  Page,
  FavoriteState,
} from './shared';
export type { SessionUser } from '../features/auth/types';
export type { Anime, Franchise } from '../features/catalog/types';
export type { Status, ScoreRecord, SeasonEntry, ListEntry } from '../features/lists/types';
export type { ReviewKind, Review, UserReviewState, Comment } from '../features/reviews/types';
export type { Profile, Membership, FollowState, FollowRequest } from '../features/profiles/types';
export type { FeedItem } from '../features/feed/types';
export type { Folder, CatalogFavorite, SavedText } from '../features/favorites/types';
export type { SocialNotification } from '../features/notifications/types';
export type { Report, ModerationEvent } from '../features/moderation/types';
