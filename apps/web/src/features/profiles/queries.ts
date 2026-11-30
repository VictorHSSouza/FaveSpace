import { useQuery } from '@tanstack/vue-query';
import { computed, type Ref } from 'vue';

import { currentUser } from '../auth/session';
import * as api from './api';

export const queryKeys = {
  ownProfile: () => ['profile', 'me'] as const,
  profile: (id: number) => ['profile', id] as const,
  profileLists: (id: number, currentPage: Ref<number>) =>
    ['profile-lists', id, currentPage] as const,
  profilePeople: (
    id: number,
    currentPage: Ref<number>,
    section: Ref<'lists' | 'followers' | 'following' | 'characters'>,
  ) => ['relationships', id, section, currentPage] as const,
  blocks: (currentPage: Ref<number>) => ['relationships', 'blocks', currentPage] as const,
  closeFriends: (currentPage: Ref<number>) =>
    ['relationships', 'close-friends', currentPage] as const,
  closeCandidates: (currentPage: Ref<number>) =>
    ['relationships', 'close-candidates', currentPage] as const,
  followRequests: (direction: Ref<'received' | 'sent'>, currentPage: Ref<number>) =>
    ['relationships', 'follow-requests', direction, currentPage] as const,
};

export function useOwnProfileQuery() {
  return useQuery({
    queryKey: queryKeys.ownProfile(),
    queryFn: ({ signal }) => api.getOwnProfile(signal),
    enabled: computed(() => Boolean(currentUser.value)),
  });
}

export function useProfileQuery(id: number) {
  return useQuery({
    queryKey: queryKeys.profile(id),
    queryFn: ({ signal }) => api.getProfile(id, signal),
  });
}

export function useProfileListsQuery(
  id: number,
  currentPage: Ref<number>,
  profile: ReturnType<typeof useProfileQuery>,
  section: Ref<'lists' | 'followers' | 'following' | 'characters'>,
) {
  return useQuery({
    queryKey: queryKeys.profileLists(id, currentPage),
    queryFn: ({ signal }) => api.getProfileLists(id, currentPage.value, signal),
    enabled: computed(
      () =>
        profile.data.value?.can_view_content === true &&
        section.value === 'lists' &&
        !profile.error.value,
    ),
  });
}

export function useProfilePeopleQuery(
  id: number,
  currentPage: Ref<number>,
  profile: ReturnType<typeof useProfileQuery>,
  section: Ref<'lists' | 'followers' | 'following' | 'characters'>,
) {
  return useQuery({
    queryKey: queryKeys.profilePeople(id, currentPage, section),
    queryFn: ({ signal }) =>
      api.getRelationships(
        id,
        section.value === 'following' ? 'following' : 'followers',
        currentPage.value,
        signal,
      ),
    enabled: computed(
      () =>
        profile.data.value?.can_view_content === true &&
        ['followers', 'following'].includes(section.value) &&
        !profile.error.value,
    ),
  });
}

export function useBlocksQuery(currentPage: Ref<number>, tab: Ref<string>) {
  return useQuery({
    queryKey: queryKeys.blocks(currentPage),
    queryFn: ({ signal }) => api.getBlocks(currentPage.value, signal),
    enabled: computed(() => tab.value === 'bloqueios'),
  });
}

export function useCloseFriendsQuery(currentPage: Ref<number>, view: Ref<'members' | 'followers'>) {
  return useQuery({
    queryKey: queryKeys.closeFriends(currentPage),
    queryFn: ({ signal }) => api.getCloseFriends(currentPage.value, signal),
    enabled: () => view.value === 'members',
  });
}

export function useCloseCandidatesQuery(
  currentPage: Ref<number>,
  view: Ref<'members' | 'followers'>,
) {
  return useQuery({
    queryKey: queryKeys.closeCandidates(currentPage),
    queryFn: ({ signal }) =>
      api.getRelationships(currentUser.value!.id, 'followers', currentPage.value, signal),
    enabled: () => view.value === 'followers' && Boolean(currentUser.value),
  });
}

export function useFollowRequestsQuery(
  direction: Ref<'received' | 'sent'>,
  currentPage: Ref<number>,
) {
  return useQuery({
    queryKey: queryKeys.followRequests(direction, currentPage),
    queryFn: ({ signal }) => api.getFollowRequests(direction.value, currentPage.value, signal),
  });
}
