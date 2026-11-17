import { page, resource, send } from '../../lib/http';
import type { Review, ReviewKind, Comment } from './types';
const reviewPath = (kind: ReviewKind, id: number) => `/reviews/${kind}/${id}`;
export const getReview = (kind: ReviewKind, id: number, signal?: AbortSignal) =>
  resource<Review>(reviewPath(kind, id), signal);
export const getComments = (
  kind: ReviewKind,
  id: number,
  currentPage: number,
  signal?: AbortSignal,
) => page<Comment>(`${reviewPath(kind, id)}/comments`, { page: currentPage }, signal);
export const addComment = (
  kind: ReviewKind,
  id: number,
  body: { body: string; contains_spoilers: boolean; parent_id: number | null },
) => send('post', `${reviewPath(kind, id)}/comments`, body);
export const updateComment = (id: number, body: { body: string; contains_spoilers: boolean }) =>
  send('patch', `/comments/${id}`, body);
export const removeComment = (id: number) => send('delete', `/comments/${id}`);
export const favoriteComment = (id: number, active: boolean) =>
  send(active ? 'delete' : 'post', `/comments/${id}/favorite`);
export const reportReview = (kind: ReviewKind, id: number, reason: string) =>
  send('post', `${reviewPath(kind, id)}/reports`, { reason });
export const reportComment = (id: number, reason: string) =>
  send('post', `/comments/${id}/reports`, { reason });
export const interactWithReview = (
  kind: ReviewKind,
  id: number,
  action: 'like' | 'share' | 'favorite',
  active: boolean,
) => send(active ? 'delete' : 'post', `${reviewPath(kind, id)}/${action}`);
