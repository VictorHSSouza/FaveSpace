import type { RouteLocationRaw } from 'vue-router';
import type { FavoritesSummary, ReviewKind, SavedReview, Visibility } from '@/api/types';
import { audiences, plural } from './format';

export type FavoritesTab = 'animes' | 'characters' | 'reviews';

/** Aba na URL: /colecoes/favoritos?aba=resenhas. Animes é a primeira e fica sem parâmetro. */
export const favoritesSlugs: Record<FavoritesTab, string | undefined> = {
  animes: undefined,
  characters: 'personagens',
  reviews: 'resenhas',
};

export const favoritesTabFromSlug = (slug: unknown): FavoritesTab =>
  (Object.keys(favoritesSlugs) as FavoritesTab[]).find((tab) => favoritesSlugs[tab] === slug) ??
  'animes';

/** Sem `ownerId` são os meus; com ele, os que a pessoa deixou visíveis. */
export const favoritesRoute = (
  tab: FavoritesTab = 'animes',
  ownerId?: number,
): RouteLocationRaw => ({
  ...(ownerId ? { name: 'user-favorites', params: { id: ownerId } } : { name: 'favorites' }),
  query: favoritesSlugs[tab] ? { aba: favoritesSlugs[tab] } : {},
});

/** Quem vê os favoritos, para o rótulo do cartão e da página. */
export const favoritesAudience = (visibility: Visibility = 'private') =>
  visibility === 'private' ? 'Só você vê' : `Visível: ${audiences[visibility].label}`;

export const favoritesTotal = (summary: FavoritesSummary) =>
  summary.animes_count + summary.characters_count + summary.reviews_count;

/** "8 animes · 1 personagem", sem as partes vazias. */
export const favoritesSummaryText = (summary: FavoritesSummary) =>
  [
    summary.animes_count && plural(summary.animes_count, 'anime', 'animes'),
    summary.characters_count && plural(summary.characters_count, 'personagem', 'personagens'),
    summary.reviews_count && plural(summary.reviews_count, 'resenha', 'resenhas'),
  ]
    .filter(Boolean)
    .join(' · ') || 'Marque o coração em um anime ou personagem.';

export const savedReviewKind = (type: SavedReview['type']) =>
  type.replace('_review', '') as ReviewKind;
