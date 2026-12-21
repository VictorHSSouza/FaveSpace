import { describe, expect, it } from 'vitest';
import {
  characterSubtitle,
  compatibilityLabel,
  formatScore,
  premiereDay,
  quoteAuthor,
  safeImage,
  seasonLabel,
  statusLabel,
  tierTone,
  yearRange,
} from '@/lib/format';
import { ApiError, buildQuery } from '@/lib/http';
import { entryView } from '@/lib/library';
import type { LibraryEntry } from '@/api/types';

describe('format', () => {
  it('formata notas com uma casa decimal', () => {
    expect(formatScore(10)).toBe('10,0');
    expect(formatScore('8.55')).toBe('8,6');
    expect(formatScore(null)).toBe('—');
  });

  it('traduz status, estações e intervalos de ano', () => {
    expect(statusLabel('Plan to Watch')).toBe('Quero assistir');
    expect(statusLabel(null)).toBe('Sem status');
    expect(seasonLabel('FALL', 2023)).toBe('Outono de 2023');
    expect(yearRange(2023, 2026)).toBe('2023–2026');
    expect(yearRange(2023, 2023)).toBe('2023');
  });

  it('dá a cor do tier pela posição na escala', () => {
    // As 11 cores na ordem da paleta; o último tier da escala é sempre cinza.
    const order = [0, 1, 2, 3, 4, 5, 6, 7, 8, 9].map((rank) => tierTone(rank).split('-')[1]);
    expect(order).toEqual([
      'red',
      'orange',
      'yellow',
      'lime',
      'green',
      'teal',
      'blue',
      'purple',
      'fuchsia',
      'pink',
    ]);
    expect(tierTone(10)).toContain('gray');
    expect(tierTone(12)).toContain('gray');
    expect(tierTone(6, null, true)).toContain('gray');
    expect(tierTone(0, 'teal', true)).toContain('teal');
    expect(tierTone(null)).toBe('text-muted');
    expect(tierTone(0, 'teal')).toContain('teal');
    expect(tierTone(null, 'pink')).toContain('pink');
    expect(tierTone(2, 'gold')).toContain('yellow');
  });

  it('rejeita URLs de imagem que não são http(s)', () => {
    expect(safeImage('javascript:alert(1)')).toBeUndefined();
    expect(safeImage('https://cdn.example/a.jpg')).toBe('https://cdn.example/a.jpg');
  });

  it('trata as capas genéricas dos provedores como "sem capa"', () => {
    expect(
      safeImage('https://s4.anilist.co/file/anilistcdn/media/anime/cover/medium/default.jpg'),
    ).toBeUndefined();
    expect(
      safeImage('https://cdn.myanimelist.net/img/sp/icon/apple-touch-icon-256.png'),
    ).toBeUndefined();
    const real = 'https://s4.anilist.co/file/anilistcdn/media/anime/cover/medium/bx1-GCs.png';
    expect(safeImage(real)).toBe(real);
  });
});

describe('buildQuery', () => {
  it('omite vazios e serializa arrays e booleanos no formato do Laravel', () => {
    expect(buildQuery({ q: '', page: 2, favorite: true, genre_ids: [1, 2], x: undefined })).toBe(
      '?page=2&favorite=1&genre_ids%5B%5D=1&genre_ids%5B%5D=2',
    );
    expect(buildQuery({})).toBe('');
  });
});

describe('entryView', () => {
  it('monta os dados de apresentação a partir da entrada da API', () => {
    const view = entryView({
      id: 7,
      franchise: { id: 1, title: 'Sousou no Frieren', title_english: 'Frieren', image: null },
      status: { id: 2, status: 'Completed' },
      score: 10,
      favorite: false,
      viewer_favorited: true,
      tier: { id: 1, name: 'S', minimum_score: 9, rank: 1 },
      reviews: [{ id: 1, review: 'Obra-prima', is_current: true }],
      seasons: [{}, {}],
      created_at: '2026-11-20T12:00:00Z',
    } as unknown as LibraryEntry);
    expect(view).toMatchObject({
      title: 'Frieren',
      tier: { name: 'S', rank: 1 },
      favorite: true,
      review: 'Obra-prima',
      meta: 'Completo · 2 temporadas',
      to: { name: 'entry', params: { id: 7 } },
    });
  });
});

describe('validação', () => {
  it('traduz as mensagens do Laravel por campo', () => {
    const error = new ApiError(422, {
      errors: {
        email: ['The email field must be a valid email address.'],
        password: [
          'The password field must be at least 8 characters.',
          'The password field confirmation does not match.',
        ],
        token: ['The reset token is invalid or expired.'],
        other: ['Mensagem desconhecida.'],
      },
    });
    expect(error.fields).toEqual({
      email: ['Informe um e-mail válido.'],
      password: ['Use pelo menos 8 caracteres.', 'As senhas não conferem.'],
      token: ['Este link é inválido ou expirou.'],
      other: ['Mensagem desconhecida.'],
    });
  });
});

describe('compatibilityLabel', () => {
  it('resume a porcentagem em uma frase', () => {
    expect(compatibilityLabel(92)).toBe('Gostos quase idênticos');
    expect(compatibilityLabel(70)).toBe('Combinam bastante');
    expect(compatibilityLabel(59)).toBe('Algumas afinidades');
    expect(compatibilityLabel(30)).toBe('Gostos bem diferentes');
  });
});

describe('quoteAuthor', () => {
  it('credita a curadoria ao FaveSpace e mantém quem sugeriu', () => {
    expect(quoteAuthor({ submitter: null })).toBe('FaveSpace');
    expect(quoteAuthor({})).toBe('FaveSpace');
    expect(quoteAuthor({ submitter: { id: 3, name: 'Yudie', username: 'yudie' } })).toBe('Yudie');
  });
});

describe('premiereDay', () => {
  const now = new Date(2027, 0, 4, 22, 30);
  it('diz hoje e amanhã pelo calendário, sem fuso', () => {
    expect(premiereDay('2027-01-04', now)).toBe('hoje');
    expect(premiereDay('2027-01-05', now)).toBe('amanhã');
  });
  it('mostra o dia da semana e a data nos outros dias', () => {
    expect(premiereDay('2027-01-09', now)).toBe('sáb., 9 jan.');
  });
});

describe('characterSubtitle', () => {
  it('mostra o apelido que trouxe o personagem antes da obra', () => {
    expect(
      characterSubtitle({ matched_nickname: 'Charizard', origin_title: 'Pocket Monsters' }),
    ).toBe('conhecido como Charizard · Pocket Monsters');
    expect(characterSubtitle({ matched_nickname: 'Deku', name_kanji: '緑谷 出久' })).toBe(
      'conhecido como Deku',
    );
  });

  it('sem apelido, fica a obra ou o nome em japonês', () => {
    expect(characterSubtitle({ origin_title: 'Sousou no Frieren', name_kanji: 'フェルン' })).toBe(
      'Sousou no Frieren',
    );
    expect(characterSubtitle({ name_kanji: 'フェルン' })).toBe('フェルン');
  });
});
