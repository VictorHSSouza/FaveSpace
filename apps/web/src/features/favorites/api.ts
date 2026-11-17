import { page, send } from '../../lib/http';
import type { CatalogFavorite, SavedText, Folder } from './types';
export const getFolders = (currentPage: number, signal?: AbortSignal) =>
  page<Folder>('/favorite-folders', { page: currentPage }, signal);
export const getCatalogFavorites = (
  currentPage: number,
  type: string,
  folder: string,
  signal?: AbortSignal,
) =>
  page<CatalogFavorite>(
    '/me/favorites/catalog',
    {
      page: currentPage,
      type: folder !== '' ? 'list' : type || undefined,
      folder_id: folder !== '' ? Number(folder) : undefined,
    },
    signal,
  );
export const getSavedTexts = (currentPage: number, type: string, signal?: AbortSignal) =>
  page<SavedText>('/me/favorites/texts', { page: currentPage, type: type || undefined }, signal);
export const saveFolder = (id: number | undefined, name: string) =>
  send(
    id == null ? 'post' : 'patch',
    id == null ? '/favorite-folders' : `/favorite-folders/${id}`,
    { name },
  );
export const removeFolder = (id: number) => send('delete', `/favorite-folders/${id}`);
export const removeFavorite = (id: number, text: boolean) =>
  send('delete', `/me/favorites/${text ? 'texts' : 'catalog'}/${id}`);
export const moveFavorite = (id: number, folderId: number | null) =>
  send('patch', `/me/favorites/catalog/${id}`, { folder_id: folderId });
