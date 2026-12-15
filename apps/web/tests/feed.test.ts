import { describe, expect, it } from 'vitest';
import type { FeedCard, FeedCardItem } from '@/api/types';
import {
  appendCards,
  feedAction,
  feedGroupNoun,
  feedReason,
  feedSubject,
  recallFeed,
  rememberFeed,
  reviewKindFromSlug,
  reviewRoute,
} from '@/lib/feed';

const user = { id: 7, name: 'Ana' };
const anime = (id: number): FeedCardItem => ({
  kinds: ['scored'],
  score: 8,
  occurred_at: '2026-12-10T10:00:00Z',
  entry: {
    type: 'franchise_list_update',
    id,
    user,
    franchise: { id: id * 10, title: `Anime ${id}`, image: null },
    score: 8,
    review: null,
    review_id: null,
    version_number: null,
    updated_at: '2026-12-10T10:00:00Z',
  },
});
const character = (id: number): FeedCardItem => ({
  ...anime(id),
  entry: {
    type: 'character_review_update',
    id,
    user,
    character: { id: id * 10, name: `Personagem ${id}` } as never,
    score: 9,
    review: 'Ótimo',
    review_id: 1,
    version_number: 1,
    updated_at: '2026-12-10T10:00:00Z',
  },
});
const card = (key: string, items: FeedCardItem[], total = items.length): FeedCard => ({
  key,
  type: items.length > 1 ? 'group' : 'single',
  user,
  occurred_at: '2026-12-10T10:00:00Z',
  reason: null,
  kinds: ['scored'],
  items_total: total,
  items,
});

describe('feed', () => {
  it('descreve o que aconteceu, com a ação mais forte primeiro', () => {
    expect(feedAction(['scored'])).toBe('avaliou');
    expect(feedAction(['reviewed', 'scored'])).toBe('escreveu sobre e avaliou');
    expect(feedAction(['scored', 'reviewed', 'completed'])).toBe(
      'concluiu, escreveu sobre e avaliou',
    );
    expect(feedAction([])).toBe('atualizou');
  });

  it('mostra o motivo do cartão, menos o óbvio "você segue"', () => {
    expect(feedReason('taste')).toBe('Gosto parecido com o seu');
    expect(feedReason('trending')).toBe('Em alta na comunidade');
    expect(feedReason('community')).toBe('Da comunidade');
    expect(feedReason('following')).toBeNull();
    expect(feedReason(null)).toBeNull();
  });

  it('conta o grupo pelo total e pelo tipo dos itens', () => {
    expect(feedGroupNoun(card('a', [anime(1), anime(2)], 5))).toBe('5 animes');
    expect(feedGroupNoun(card('b', [character(1), character(2)]))).toBe('2 personagens');
    expect(feedGroupNoun(card('c', [anime(1), character(2)]))).toBe('2 itens');
    expect(feedGroupNoun(card('d', [anime(1)]))).toBe('1 anime');
  });

  it('leva cada capa do grupo para a entrada da pessoa', () => {
    expect(feedSubject(anime(3).entry)).toEqual({
      title: 'Anime 3',
      image: null,
      to: { name: 'user-entry', params: { userId: 7, id: 3 } },
    });
    expect(feedSubject(character(4).entry).to).toEqual({
      name: 'user-character',
      params: { userId: 7, id: 40 },
    });
  });

  it('junta páginas sem repetir cartão', () => {
    const first = [card('e1', [anime(1)]), card('e2', [anime(2)])];
    const next = [card('e2', [anime(2)]), card('e3', [anime(3)])];
    expect(appendCards(first, next).map((item) => item.key)).toEqual(['e1', 'e2', 'e3']);
  });
});

describe('tela da resenha', () => {
  it('usa o tipo em português na URL e volta ao tipo da API', () => {
    expect(reviewRoute('franchise', 5)).toEqual({
      name: 'review',
      params: { tipo: 'anime', id: '5' },
    });
    expect(reviewRoute('anime', 6)).toMatchObject({ params: { tipo: 'temporada' } });
    expect(reviewRoute('character', 7)).toMatchObject({ params: { tipo: 'personagem' } });
    expect(reviewKindFromSlug('temporada')).toBe('anime');
    expect(reviewKindFromSlug('personagem')).toBe('character');
    expect(reviewKindFromSlug('outro')).toBeNull();
  });

  it('o feed lembra os cartões uma vez, na mesma aba e por 10 minutos', () => {
    const cards = [card('e1', [anime(1)])];
    rememberFeed({ tab: 'for_you', cards, cursor: 'abc' }, 0);
    expect(recallFeed('for_you', 1000)).toMatchObject({ cards, cursor: 'abc' });
    expect(recallFeed('for_you', 1000)).toBeNull();

    rememberFeed({ tab: 'for_you', cards, cursor: null }, 0);
    expect(recallFeed('following', 1000)).toBeNull();
    rememberFeed({ tab: 'for_you', cards, cursor: null }, 0);
    expect(recallFeed('for_you', 10 * 60 * 1000)).toBeNull();
  });
});
