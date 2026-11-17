import { page, send } from '../../lib/http';
import type { SocialNotification } from './types';
export const getNotifications = (currentPage: number, signal?: AbortSignal) =>
  page<SocialNotification>('/notifications', { page: currentPage }, signal);
export const readNotification = (id: string) => send('patch', `/notifications/${id}`);
