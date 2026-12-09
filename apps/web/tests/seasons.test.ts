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

  it('põe as séries fora da linha principal em "Spin-offs e curtas", logo após as temporadas', () => {
    const groups = groupSeasons(
      [
        { id: 1, anime: { type: 'TV' } },
        { id: 2, anime: { type: 'TV', spin_off: true } },
        { id: 3, anime: { type: 'MOVIE', spin_off: false } },
        { id: 4, anime: { type: 'TV_SHORT', spin_off: true } },
        { id: 5, anime: { type: 'TV', spin_off: false } },
        // Só séries viram spin-off: um filme marcado continua em Filmes.
        { id: 6, anime: { type: 'MOVIE', spin_off: true } },
      ],
      (item) => item.anime,
    );

    expect(groups.map((item) => [item.label, item.items.map((season) => season.id)])).toEqual([
      ['Temporadas', [1, 5]],
      ['Spin-offs e curtas', [2, 4]],
      ['Filmes', [3, 6]],
    ]);
    expect(groups.map((item) => item.collapsed)).toEqual([false, false, false]);
    expect(seasonsSummary(groups)).toBe('2 temporadas · 2 spin-offs e curtas · 2 filmes');
  });

  it('põe um anime para a web de um episódio em OVAs e especiais, mesmo na linha principal', () => {
    const groups = groupSeasons(
      [
        { id: 1, anime: { type: 'TV', episodes: 1100 } },
        { id: 2, anime: { type: 'ONA', episodes: 1, spin_off: false } },
        { id: 3, anime: { type: 'ONA', episodes: 1, spin_off: true } },
        { id: 4, anime: { type: 'ONA', episodes: 5, spin_off: true } },
        { id: 5, anime: { type: 'ONA', episodes: null } },
      ],
      (item) => item.anime,
    );

    expect(groups.map((item) => [item.key, item.items.map((season) => season.id)])).toEqual([
      ['series', [1, 5]],
      ['spinOffs', [4]],
      ['extras', [2, 3]],
    ]);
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
