import { describe, expect, it } from 'vitest';
import {
  favoritesAudience,
  favoritesRoute,
  favoritesSummaryText,
  favoritesTabFromSlug,
  favoritesTotal,
} from '../src/lib/favorites';

const summary = (animes: number, characters: number, reviews: number) => ({
  animes_count: animes,
  characters_count: characters,
  reviews_count: reviews,
  covers: [],
});

describe('favoritos', () => {
  it('resume os números sem as partes vazias', () => {
    expect(favoritesSummaryText(summary(8, 1, 3))).toBe('8 animes · 1 personagem · 3 resenhas');
    expect(favoritesSummaryText(summary(0, 0, 1))).toBe('1 resenha');
    expect(favoritesSummaryText(summary(0, 0, 0))).toContain('coração');
    expect(favoritesTotal(summary(8, 1, 3))).toBe(12);
  });

  it('guarda a aba na URL e volta aos animes quando ela não existe', () => {
    expect(favoritesRoute('reviews')).toEqual({ name: 'favorites', query: { aba: 'resenhas' } });
    expect(favoritesRoute()).toEqual({ name: 'favorites', query: {} });
    expect(favoritesRoute('characters', 7)).toEqual({
      name: 'user-favorites',
      params: { id: 7 },
      query: { aba: 'personagens' },
    });
    expect(favoritesTabFromSlug('personagens')).toBe('characters');
    expect(favoritesTabFromSlug('outra')).toBe('animes');
  });

  it('diz quem vê, e sem resposta da API considera só o dono', () => {
    expect(favoritesAudience('private')).toBe('Só você vê');
    expect(favoritesAudience()).toBe('Só você vê');
    expect(favoritesAudience('friends')).toBe('Visível: Amigos');
  });
});
