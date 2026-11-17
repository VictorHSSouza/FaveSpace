import * as api from './api';

import { useRouter } from 'vue-router';
import type { SocialNotification } from './types';

import { invalidateAfter } from '../../lib/query';
import { useAction } from '../../lib/action';
import { canWrite } from '../auth/session';
import { notificationPath } from './notification';

export function useNotificationActions() {
  const router = useRouter();
  const { busy, error, run } = useAction();
  async function open(item: SocialNotification) {
    await run(async () => {
      if (!item.read_at && canWrite()) {
        await api.readNotification(item.id);
        await invalidateAfter('notificationRead');
      }
      const path = notificationPath(item);
      if (path) await router.push(path);
    });
  }

  return { busy, error, open };
}
