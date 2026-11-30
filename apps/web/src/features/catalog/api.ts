import { page, resource, send } from '../../lib/http';
import type { Anime, Franchise, Character } from './types';
export type CatalogKind = 'anime' | 'franchise';
const catalogPath = (kind: CatalogKind) => `/anime${kind === 'franchise' ? '/franchises' : ''}`;
export const searchCatalog = (
  kind: CatalogKind,
  q: unknown,
  currentPage: number,
  signal?: AbortSignal,
) =>
  page<Anime | Franchise>(
    `${catalogPath(kind)}${q ? '/search' : ''}`,
    { q, page: currentPage },
    signal,
  );
export const getCatalogDetail = (kind: CatalogKind, id: number, signal?: AbortSignal) =>
  resource<Anime | Franchise>(`${catalogPath(kind)}/${id}`, signal);
export const favoriteCatalog = (kind: CatalogKind, id: number, active: boolean) =>
  send(active ? 'delete' : 'post', `${catalogPath(kind)}/${id}/favorite`);
export const getCharacters = (
  kind: CatalogKind,
  id: number,
  currentPage: number,
  signal?: AbortSignal,
) => page<Character>('/character', { [`${kind}_id`]: id, page: currentPage }, signal);
