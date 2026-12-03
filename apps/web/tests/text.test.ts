import { describe, expect, it } from 'vitest';
import { cleanAbout, timeAgo } from '@/lib/format';

describe('cleanAbout', () => {
  it('remove spoilers, links, negrito e <br> do markdown do AniList', () => {
    const about =
      '__Height:__ 155 cm<br>Uma **elfa** de [Frieren](https://anilist.co/x).\n\n\n~!Spoiler aqui!~Fim.';
    expect(cleanAbout(about)).toBe('Height: 155 cm\nUma elfa de Frieren.\n\nFim.');
  });

  it('remove itálico sem mexer em nomes com sublinhado', () => {
    expect(cleanAbout('Protagonista de _Sousou no Frieren_ e *mestra* de snake_case.')).toBe(
      'Protagonista de Sousou no Frieren e mestra de snake_case.',
    );
  });

  it('devolve texto vazio sem conteúdo', () => {
    expect(cleanAbout(null)).toBe('');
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
