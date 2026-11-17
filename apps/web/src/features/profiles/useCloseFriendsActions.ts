import * as api from './api';

import type { Membership, Profile } from './types';
import { resetSocialCache } from '../../lib/query';
import { useAction } from '../../lib/action';

import type { Ref } from 'vue';
export function useCloseFriendsActions(
  view: Ref<'members' | 'followers'>,
  currentPage: Ref<number>,
) {
  const { busy, error, run } = useAction();
  async function add(person: Profile) {
    await run(async () => {
      await api.addCloseFriend(person.id);
      view.value = 'members';
      currentPage.value = 1;
      await resetSocialCache();
    });
  }
  async function remove(item: Membership) {
    await run(async () => {
      await api.removeCloseFriend(item.id);
      await resetSocialCache();
    });
  }

  return { busy, error, add, remove };
}
