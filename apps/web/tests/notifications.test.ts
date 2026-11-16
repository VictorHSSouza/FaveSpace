import { expect, it } from 'vitest';
import { notificationPath, notificationLabel } from '../src/features/notifications/notification';
import type { SocialNotification } from '../src/types/api';
const item = (data: SocialNotification['data']): SocialNotification => ({
  id: 'uuid',
  read_at: null,
  created_at: '2026-11-13',
  data,
});
it('abre solicitações na gestão de follows', () =>
  expect(notificationPath(item({ action: 'follow_requested', follow_request_id: 1 }))).toBe(
    '/configuracoes?aba=solicitacoes',
  ));
it('abre o perfil que aceitou a solicitação', () => {
  expect(notificationPath(item({ action: 'follow_accepted', actor_id: 8 }))).toBe('/perfil/8');
  expect(notificationLabel(item({ action: 'follow_accepted' }))).toContain('aceita');
  expect(notificationPath(item({ action: 'follow_accepted' }))).toBeUndefined();
  expect(notificationPath(item({ action: 'close_friend_invitation' }))).toBeUndefined();
});
it('mantém IDs de reviews vinculados ao tipo correto', () => {
  expect(notificationPath(item({ review_kind: 'anime', review_id: 4 }))).toBe('/reviews/anime/4');
  expect(notificationPath(item({ review_id: 4 }))).toBeUndefined();
});
