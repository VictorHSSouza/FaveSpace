import { page, resource, send } from '../../lib/http';
import type { Profile, FollowState, FollowRequest, Membership } from './types';
import type { ListEntry } from '../lists/types';
import type { ProfileVisibility } from '../../types/shared';
export interface ProfilePatch {
  name?: string;
  username?: string | null;
  avatar?: string | null;
  bio?: string | null;
  visibility?: ProfileVisibility;
}
export const getOwnProfile = (signal?: AbortSignal) => resource<Profile>('/profile/me', signal);
export const getProfile = (id: number, signal?: AbortSignal) =>
  resource<Profile>(`/profile/${id}`, signal);
export const updateProfile = (body: ProfilePatch) =>
  send<{ data: Profile }>('put', '/profile/me', body);
export const getProfileLists = (id: number, currentPage: number, signal?: AbortSignal) =>
  page<ListEntry>(`/anime/users/${id}/lists`, { page: currentPage }, signal);
export const getRelationships = (
  id: number,
  section: string,
  currentPage: number,
  signal?: AbortSignal,
) => page<Profile>(`/users/${id}/${section}`, { page: currentPage }, signal);
export const followUser = (id: number) =>
  send<{ data: FollowState }>('post', `/users/${id}/follow`);
export const unfollowUser = (id: number) => send('delete', `/users/${id}/follow`);
export const blockUser = (id: number) => send('post', `/users/${id}/block`);
export const unblockUser = (id: number) => send('delete', `/users/${id}/block`);
export const removeFollower = (id: number) => send('delete', `/me/followers/${id}`);
export const addCloseFriend = (id: number) => send('post', `/users/${id}/close-friends`);
export const removeCloseFriend = (id: number) => send('delete', `/close-friends/${id}`);
export const getCloseFriends = (currentPage: number, signal?: AbortSignal) =>
  page<Membership>('/me/close-friends', { page: currentPage }, signal);
export const getFollowRequests = (
  direction: 'received' | 'sent',
  currentPage: number,
  signal?: AbortSignal,
) => page<FollowRequest>('/me/follow-requests', { direction, page: currentPage }, signal);
export const decideFollowRequest = (id: number, decision: 'accepted' | 'declined') =>
  send('patch', `/follow-requests/${id}`, { decision });
export const getBlocks = (currentPage: number, signal?: AbortSignal) =>
  page<{ id: number; blocked_id: number }>('/blocks', { page: currentPage }, signal);
