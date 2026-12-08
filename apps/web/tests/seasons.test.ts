import { describe, expect, it } from 'vitest';
import { animeTypeLabel, groupSeasons, seasonPhrase, seasonsSummary } from '@/lib/seasons';

const part = (id: number, type: string | null) => ({ id, anime: { type } });
const group = (items: ReturnType<typeof part>[]) => groupSeasons(items, (item) => item.anime);

describe('groupSeasons', () => {
  it('separa por tipo na ordem séries, filmes, OVAs e especiais, outros, mantendo a ordem recebida', () => {
    const groups = group([
      part(1, 'SPECIAL'),
      part(2, 'TV'),
      part(3, 'MOVIE'),
      part(4, 'ONA'),
      part(5, null),
      part(6, 'tv_short'),
      part(7, 'MUSIC'),
      part(8, 'OVA'),
    ]);

    expect(groups.map((item) => [item.key, item.items.map((season) => season.id)])).toEqual([
      ['series', [2, 4, 6]],
      ['movies', [3]],
      ['extras', [1, 8]],
      ['others', [5, 7]],
    ]);
    expect(groups.map((item) => item.collapsed)).toEqual([false, false, false, true]);
  });

  it('omite grupos vazios e resume só os que existem', () => {
    const groups = group([part(1, 'TV'), part(2, 'TV'), part(3, 'MOVIE')]);

    expect(groups.map((item) => item.label)).toEqual(['Temporadas', 'Filmes']);
    expect(seasonsSummary(groups)).toBe('2 temporadas · 1 filme');
    expect(seasonsSummary(group([part(1, 'OVA')]))).toBe('1 OVA ou especial');
    expect(seasonsSummary(group([]))).toBe('');
  });
});

describe('rótulos de tipo', () => {
  it('nomeia o formato e a parte na frase do feed', () => {
    expect(animeTypeLabel('ONA')).toBe('Web');
    expect(animeTypeLabel('TV_SHORT')).toBe('TV curta');
    expect(animeTypeLabel(null)).toBe('');
    expect(['TV', 'ONA', 'MOVIE', 'OVA', 'SPECIAL', 'MUSIC', null].map(seasonPhrase)).toEqual([
      'a temporada',
      'a temporada',
      'o filme',
      'o OVA',
      'o especial',
      '',
      '',
    ]);
  });
});
