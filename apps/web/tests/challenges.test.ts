import { describe, expect, it } from 'vitest';
import {
  challengeFormat,
  draftPayload,
  draftProblem,
  emptyGroup,
  groupKey,
  groupKind,
  groupName,
  groupOrigin,
  timeLeft,
} from '@/lib/challenges';

const person = (id: number, name = `P${id}`, origin = 'Show') => ({
  id,
  name,
  image: null,
  origin_title: origin,
  origin_title_english: null,
});

describe('challenges', () => {
  it('descreve o formato do desafio', () => {
    expect(challengeFormat({ group_size: 1, max_picks: 5 })).toBe('Top 5 de personagens');
    expect(challengeFormat({ group_size: 2, max_picks: 5 })).toBe('Top 5 de duplas');
    expect(challengeFormat({ group_size: 3, max_picks: 3 })).toBe('Top 3 de trios');
    expect(challengeFormat({ group_size: 4, max_picks: 5 })).toBe('Top 5 de grupos de 4');
  });

  it('nomeia o grupo e junta as obras sem repetir', () => {
    expect(groupName([person(1, 'Subaru'), person(2, 'Emilia')])).toBe('Subaru & Emilia');
    expect(groupOrigin([person(1, 'A', 'Re:ZERO'), person(2, 'B', 'Re:ZERO')])).toBe('Re:ZERO');
    expect(groupOrigin([person(1, 'A', 'X'), person(2, 'B', 'Y')])).toBe('X · Y');
  });

  it('usa a mesma chave para qualquer ordem', () => {
    expect(groupKey([87, 12])).toBe('12-87');
    expect(groupKey([12, 87])).toBe('12-87');
  });

  it('aponta o que falta antes de enviar', () => {
    expect(draftProblem([emptyGroup(2)])).toBe('Escolha pelo menos uma posição.');
    expect(draftProblem([[person(1), null]])).toBe('Complete a 1ª posição.');
    expect(draftProblem([[person(1), person(1)]])).toBe('A 1ª posição repete o mesmo personagem.');
    expect(
      draftProblem([
        [person(1), person(2)],
        [person(2), person(1)],
      ]),
    ).toBe('A 2ª posição repete uma escolha anterior.');
    expect(draftProblem([[person(1), person(2)], emptyGroup(2)])).toBe('');
  });

  it('envia só os grupos completos, na ordem', () => {
    expect(draftPayload([[person(3)], [null], [person(1)]])).toEqual([
      { character_ids: [3] },
      { character_ids: [1] },
    ]);
  });

  it('dá nome ao filtro pelo tamanho do grupo', () => {
    expect([1, 2, 3, 4].map(groupKind)).toEqual(['Personagens', 'Duplas', 'Trios', 'Grupos de 4']);
  });

  it('diz quanto falta para o desafio acabar', () => {
    const now = new Date(2026, 11, 20, 10);
    expect(timeLeft(null, now)).toBeNull();
    expect(timeLeft(new Date(2026, 11, 20, 9).toISOString(), now)).toBeNull();
    expect(timeLeft(new Date(2026, 11, 20, 22).toISOString(), now)).toBe('termina hoje');
    expect(timeLeft(new Date(2026, 11, 21, 8).toISOString(), now)).toBe('termina amanhã');
    expect(timeLeft(new Date(2026, 11, 23, 10).toISOString(), now)).toBe('termina em 3 dias');
  });
});
