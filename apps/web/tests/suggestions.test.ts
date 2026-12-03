import { beforeEach, describe, expect, it } from 'vitest';
import { dismissSuggestion, dismissedSuggestions, suggestionReason } from '@/lib/suggestions';

describe('suggestionReason', () => {
  const mutuals = [
    { id: 1, name: 'Ana Lima' },
    { id: 2, name: 'Bia Souza' },
  ];

  it('explica por que a pessoa foi sugerida', () => {
    expect(suggestionReason({ type: 'follows_you', mutual_count: 0, mutuals: [] })).toBe(
      'Segue você',
    );
    expect(
      suggestionReason({ type: 'mutuals', mutual_count: 1, mutuals: mutuals.slice(0, 1) }),
    ).toBe('Seguido por Ana');
    expect(suggestionReason({ type: 'mutuals', mutual_count: 2, mutuals })).toBe(
      'Seguido por Ana e Bia',
    );
    expect(suggestionReason({ type: 'mutuals', mutual_count: 5, mutuals })).toBe(
      'Seguido por Ana, Bia e +3',
    );
    expect(suggestionReason({ type: 'popular', mutual_count: 0, mutuals: [] })).toBe(
      'Popular no FaveSpace',
    );
  });
});

describe('dismissedSuggestions', () => {
  beforeEach(() => localStorage.clear());

  it('guarda quem foi dispensado', () => {
    dismissSuggestion(4);
    dismissSuggestion(9);
    expect([...dismissedSuggestions()]).toEqual([4, 9]);
  });

  it('ignora dados estragados', () => {
    localStorage.setItem('favespace:dismissed-suggestions', '{oops');
    expect(dismissedSuggestions().size).toBe(0);
  });
});
