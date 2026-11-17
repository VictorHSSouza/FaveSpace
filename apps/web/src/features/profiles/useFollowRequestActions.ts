import * as api from './api';

import type { FollowRequest } from './types';
import { statusOf } from '../../lib/http';
import { resetSocialCache } from '../../lib/query';
import { useAction } from '../../lib/action';
import { notify } from '../../lib/feedback';

export function useFollowRequestActions() {
  const { busy, error, run } = useAction();
  async function act(item: FollowRequest, decision?: 'accepted' | 'declined') {
    await run(async () => {
      try {
        if (decision) await api.decideFollowRequest(item.id, decision);
        else await api.unfollowUser(item.target_id);
      } catch (failure) {
        if (statusOf(failure) !== 404) throw failure;
        notify('Esta solicitação já foi encerrada.');
      }
      await resetSocialCache();
    });
  }

  return { busy, error, act };
}
