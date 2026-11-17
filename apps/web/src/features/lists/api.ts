import { page, resource, send } from '../../lib/http';
import type {
  ListEntry,
  SeasonEntry,
  Status,
  ScoreRecord,
  LibraryQuery,
  LibraryFilterOptions,
} from './types';
import type { Review } from '../reviews/types';
import type { ContentVisibility } from '../../types/shared';

export const listPath = (id: number, seasonId?: number) =>
  `/anime/lists/${id}${seasonId == null ? '' : `/seasons/${seasonId}`}`;
export const getLists = (currentPage: number, filters: LibraryQuery, signal?: AbortSignal) =>
  page<ListEntry>('/anime/lists', { page: currentPage, ...filters }, signal);
export const getLibraryOptions = (signal?: AbortSignal) =>
  resource<LibraryFilterOptions>('/anime/lists/filters', signal);
export const getList = (id: number, signal?: AbortSignal) =>
  resource<ListEntry>(listPath(id), signal);
export const getStatuses = (signal?: AbortSignal) =>
  resource<Status[]>('/anime/lists/statuses', signal);
export const saveList = (
  id: number | undefined,
  seasonId: number | undefined,
  body: Record<string, unknown>,
) =>
  send<{ data: ListEntry | SeasonEntry }>(
    id == null ? 'post' : 'patch',
    id == null ? '/anime/lists' : listPath(id, seasonId),
    body,
  );
export const removeList = (id: number) => send('delete', listPath(id));
export const favoriteList = (id: number, active: boolean) =>
  send(active ? 'delete' : 'post', `${listPath(id)}/favorite`);
export const getHistory = (
  id: number,
  seasonId: number | undefined,
  kind: 'reviews' | 'scores',
  currentPage: number,
  signal?: AbortSignal,
) =>
  page<Review | ScoreRecord>(
    `${listPath(id, seasonId)}/history/${kind}`,
    { page: currentPage },
    signal,
  );
export const setReviewAudience = (
  id: number,
  seasonId: number | undefined,
  reviewId: number,
  visibility: ContentVisibility,
) => send('patch', `${listPath(id, seasonId)}/reviews/${reviewId}`, { visibility });
export const removeReview = (id: number, seasonId: number | undefined, reviewId: number) =>
  send('delete', `${listPath(id, seasonId)}/reviews/${reviewId}`);
