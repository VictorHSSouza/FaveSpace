import { expect, it } from 'vitest';
import { notificationPath } from '../src/features/notifications/notification';
import type { SocialNotification } from '../src/types/api';
const item = (data: SocialNotification['data']): SocialNotification => ({
  id: 'uuid',
  read_at: null,
  created_at: '2026-11-13',
  data,
});
it('abre convites na gestão privada de amigos próximos', () =>
  expect(notificationPath(item({ action: 'close_friend_invitation', membership_id: 1 }))).toBe(
    '/configuracoes?aba=amigos',
  ));
it('mantém IDs de reviews vinculados ao tipo correto', () => {
  expect(notificationPath(item({ review_kind: 'anime', review_id: 4 }))).toBe('/reviews/anime/4');
  expect(notificationPath(item({ review_id: 4 }))).toBeUndefined();
});
