import { describe, expect, it } from 'vitest';
import { descriptionBadge, timeAgo } from '@/lib/format';

describe('descriptionBadge', () => {
  const base = { text: 'Texto.', language: 'pt-BR', has_spoilers: false };

  it('mostra o original em inglês com o provedor e o crédito', () => {
    expect(
      descriptionBadge({ ...base, language: 'en', origin: 'provider', provider: 'anilist' }),
    ).toBe('Original em inglês · Fonte: AniList');
    expect(
      descriptionBadge({
        ...base,
        language: 'en',
        origin: 'provider',
        provider: 'jikan',
        source_credit: 'Crunchyroll',
      }),
    ).toBe('Original em inglês · Fonte: MyAnimeList · Crédito: Crunchyroll');
  });

  it('identifica texto revisado, sugestão e tradução automática', () => {
    expect(descriptionBadge({ ...base, origin: 'favespace', source_credit: 'Crunchyroll' })).toBe(
      'Texto do FaveSpace · Fonte original: Crunchyroll',
    );
    expect(descriptionBadge({ ...base, origin: 'community', author: { id: 3, name: 'Ana' } })).toBe(
      'Sugerida por Ana',
    );
    expect(descriptionBadge({ ...base, origin: 'machine' })).toBe('Tradução automática');
  });
});

describe('timeAgo', () => {
  const now = new Date('2026-12-01T12:00:00Z').getTime();

  it('usa tempo relativo até um mês', () => {
    expect(timeAgo('2026-12-01T11:59:50Z', now)).toBe('agora');
    expect(timeAgo('2026-12-01T11:55:00Z', now)).toBe('há 5 minutos');
    expect(timeAgo('2026-11-29T12:00:00Z', now)).toBe('anteontem');
  });

  it('mostra a data depois de um mês', () => {
    expect(timeAgo('2026-09-01T12:00:00Z', now)).toBe('01/09/2026');
  });
});
