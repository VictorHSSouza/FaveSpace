import { page } from '../../lib/http';
import type { CharacterQuote } from './types';
export const getCharacterQuotes = (id: number, currentPage: number, signal?: AbortSignal) =>
  page<CharacterQuote>(`/character/${id}/quotes`, { page: currentPage }, signal);

// The global read contract is pending. Bind a confirmed API adapter here when published.
export const featuredQuoteSource: import('./types').FeaturedQuoteLoader | undefined = undefined;
