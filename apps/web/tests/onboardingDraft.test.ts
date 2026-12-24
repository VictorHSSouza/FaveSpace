import { beforeEach, describe, expect, it } from 'vitest';
import { clearAllDrafts, clearDraft, loadDraft, saveDraft } from '@/lib/onboardingDraft';

const naruto = { id: 7, title: 'Naruto', title_english: null, image: 'https://example.test/n.jpg' };

describe('rascunho da escolha inicial', () => {
  beforeEach(() => localStorage.clear());

  it('guarda por conta e volta igual', () => {
    saveDraft(1, { step: 2, chosen: [naruto], scores: { 7: '9' }, following: [3] });
    expect(loadDraft(1, 20)).toEqual({
      step: 2,
      chosen: [naruto],
      scores: { 7: '9' },
      following: [3],
    });
    expect(loadDraft(2, 20)).toBeNull();
  });

  it('descarta o que não confere e guarda só o necessário do cartão', () => {
    localStorage.setItem(
      'favespace.onboarding-draft.1',
      JSON.stringify({
        step: 3,
        chosen: [
          { ...naruto, description: { text: 'longo' } },
          { id: 'x', title: 'Errado' },
        ],
        scores: { 7: '8', abc: '5', 9: 4 },
        following: [3, -1, '4'],
      }),
    );
    expect(loadDraft(1, 20)).toEqual({
      step: 3,
      chosen: [naruto],
      scores: { 7: '8' },
      following: [3],
    });
    localStorage.setItem('favespace.onboarding-draft.1', '{"step":5}');
    expect(loadDraft(1, 20)).toBeNull();
    localStorage.setItem('favespace.onboarding-draft.1', 'não é JSON');
    expect(loadDraft(1, 20)).toBeNull();
  });

  it('guarda quem pode ver e ignora um valor desconhecido', () => {
    const draft = { step: 4 as const, chosen: [naruto], scores: {}, following: [] };
    saveDraft(1, { ...draft, audience: 'friends' });
    expect(loadDraft(1, 20)).toMatchObject({ step: 4, audience: 'friends' });
    localStorage.setItem(
      'favespace.onboarding-draft.1',
      JSON.stringify({ ...draft, audience: 'todos' }),
    );
    expect(loadDraft(1, 20)?.audience).toBeUndefined();
  });

  it('respeita o limite de animes', () => {
    const many = Array.from({ length: 25 }, (_, index) => ({ ...naruto, id: index + 1 }));
    saveDraft(1, { step: 1, chosen: many, scores: {}, following: [] });
    expect(loadDraft(1, 20)?.chosen).toHaveLength(20);
  });

  it('apaga o de uma conta ou todos, sem mexer no resto', () => {
    localStorage.setItem('favespace.theme', 'dark');
    saveDraft(1, { step: 1, chosen: [naruto], scores: {}, following: [] });
    saveDraft(2, { step: 1, chosen: [naruto], scores: {}, following: [] });
    clearDraft(1);
    expect(loadDraft(1, 20)).toBeNull();
    expect(loadDraft(2, 20)).not.toBeNull();
    clearAllDrafts();
    expect(loadDraft(2, 20)).toBeNull();
    expect(localStorage.getItem('favespace.theme')).toBe('dark');
  });
});
