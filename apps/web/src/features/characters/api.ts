import { page, resource, send } from '../../lib/http';
import type { Character } from '../catalog/types';
import type { CharacterEntry, CharacterFilters } from './types';
import type { Review } from '../reviews/types';
export const getCharacter = (id: number, signal?: AbortSignal) =>
  resource<Character>(`/character/${id}`, signal);
export const getCharacterCatalog = (currentPage: number, q?: string, signal?: AbortSignal) =>
  page<Character>(q ? '/character/search' : '/character', { page: currentPage, q }, signal);
export const getCharacterLibrary = (
  currentPage: number,
  filters: CharacterFilters = {},
  signal?: AbortSignal,
) => page<CharacterEntry>('/character/lists', { page: currentPage, ...filters }, signal);
export const saveCharacterEntry = (id: number | undefined, body: Record<string, unknown>) =>
  send<{ data: CharacterEntry }>(
    id == null ? 'post' : 'patch',
    id == null ? '/character/lists' : `/character/lists/${id}`,
    body,
  );
export const removeCharacterEntry = (id: number) => send('delete', `/character/lists/${id}`);
export const characterHistory = (id: number, currentPage: number, signal?: AbortSignal) =>
  page<Review>(`/character/lists/${id}/history/reviews`, { page: currentPage }, signal);
export const changeCharacterReview = (id: number, review: number, visibility: string) =>
  send('patch', `/character/lists/${id}/reviews/${review}`, { visibility });
export const deleteCharacterReview = (id: number, review: number) =>
  send('delete', `/character/lists/${id}/reviews/${review}`);
export async function getOwnCharacterEntry(id: number, name: string, signal?: AbortSignal) {
  let current = 1,
    last = 1;
  do {
    const result = await getCharacterLibrary(current, { q: name }, signal);
    const entry = result.data.find((item) => item.character_id === id);
    if (entry) return entry;
    last = result.meta.last_page;
    current++;
  } while (current <= last);
  return null;
}

export const getUserCharacters = (id: number, currentPage: number, signal?: AbortSignal) =>
  page<CharacterEntry>(`/character/users/${id}/lists`, { page: currentPage }, signal);
