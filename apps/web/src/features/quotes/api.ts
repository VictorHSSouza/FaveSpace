import { get, page, statusOf } from '../../lib/http';
import type { CharacterQuote, RandomQuote } from './types';

export const getCharacterQuotes = (id: number, currentPage: number, signal?: AbortSignal) =>
  page<CharacterQuote>(`/character/${id}/quotes`, { page: currentPage }, signal);

export async function getRandomQuote(
  language: string,
  characterId: number | undefined,
  signal: AbortSignal,
) {
  try {
    const { data } = await get<{ data: RandomQuote }>(
      '/character/quotes/random',
      {
        language,
        is_spoiler: '0',
        ...(characterId === undefined ? {} : { character_id: characterId }),
      },
      signal,
    );
    return data;
  } catch (error) {
    if (statusOf(error) === 404) return null;
    throw error;
  }
}
