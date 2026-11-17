import { useProfileQuery } from './queries';
import * as api from './api';
import { ref } from 'vue';
import { useRouter } from 'vue-router';
import type { Profile } from './types';
import { useAction } from '../../lib/action';
import { resetSocialCache } from '../../lib/query';

import { notify } from '../../lib/feedback';

export function useProfileRelationships(id: number, profile: ReturnType<typeof useProfileQuery>) {
  const router = useRouter();
  const blocking = ref(false);
  const removingFollower = ref<Profile>();
  const { busy, error, run } = useAction();
  async function follow() {
    await run(async () => {
      if (profile.data.value?.viewer_follows || profile.data.value?.viewer_follow_requested) {
        await api.unfollowUser(id);
      } else {
        const result = await api.followUser(id);
        notify(
          result.data.status === 'requested'
            ? 'Solicitação enviada.'
            : 'Você começou a seguir esta pessoa.',
        );
      }
      await resetSocialCache();
    });
  }
  async function addCloseFriend() {
    await run(async () => {
      await api.addCloseFriend(id);
      notify('Pessoa adicionada aos seus amigos próximos.');
      await resetSocialCache();
    });
  }
  async function block() {
    await run(async () => {
      await api.blockUser(id);
      blocking.value = false;
      await router.replace('/inicio');
      await resetSocialCache();
    });
  }
  async function removeFollower() {
    if (!removingFollower.value) return;
    await run(async () => {
      await api.removeFollower(removingFollower.value!.id);
      removingFollower.value = undefined;
      await resetSocialCache();
    });
  }
  async function leaveAudience() {
    const membership = profile.data.value?.viewer_close_friend_membership_id;
    if (!membership) return;
    await run(async () => {
      await api.removeCloseFriend(membership);
      await resetSocialCache();
    });
  }

  return {
    busy,
    error,
    blocking,
    removingFollower,
    follow,
    addCloseFriend,
    block,
    removeFollower,
    leaveAudience,
  };
}
