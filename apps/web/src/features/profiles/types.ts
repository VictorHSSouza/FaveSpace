import type { ProfileVisibility, User } from '../../types/shared';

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
