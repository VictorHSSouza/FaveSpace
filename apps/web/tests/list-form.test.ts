import { describe, expect, it } from 'vitest';
import { createListBody, listForm, listPatch, rebaseDraft } from '../src/features/lists/form';
import type { ListEntry } from '../src/types/api';
const entry = {
  id: 1,
  user_id: 1,
  franchise_id: 2,
  franchise: { id: 2, title: 'Franquia' },
  status_id: 4,
  status: { id: 4, status: 'Completed' },
  progress: 12,
  score: 8,
  score_manual: true,
  favorite: false,
  visibility: 'friends',
  history_visibility: 'private',
  needs_review: true,
  reviews: [],
} satisfies ListEntry;
describe('formulário transacional', () => {
  it('não reenvia Completed em alterações de uma lista legada sem review', () => {
    const initial = listForm(entry);
    expect(listPatch(initial, { ...initial, score: 9 }, null)).toEqual({ score: 9 });
  });
  it('distingue limpar nota de preservar valor', () => {
    const initial = listForm(entry);
    expect(listPatch(initial, initial, null)).toEqual({});
    expect(listPatch(initial, { ...initial, score: null }, null)).toEqual({ score: null });
  });
  it('envia o ID esperado inclusive para texto vazio', () => {
    const initial = { ...listForm(entry), review: 'Anterior' };
    expect(listPatch(initial, { ...initial, review: '' }, 42)).toEqual({
      review: '',
      expected_review_id: 42,
    });
    expect(listPatch(listForm(), { ...listForm(), review: 'Primeira' }, null)).toEqual({
      review: 'Primeira',
      expected_review_id: null,
    });
  });
  it('não cria versão ao alterar somente audiência', () => {
    const initial = listForm(entry);
    expect(listPatch(initial, { ...initial, review_visibility: 'private' }, 42)).toEqual({
      review_visibility: 'private',
    });
  });
  it('cria a lista com audiência e sem trava de concorrência de atualização', () => {
    const initial = listForm();
    const body = createListBody(3, initial, { ...initial, visibility: 'friends', review: 'Olá' });
    expect(body).toEqual({ franchise_id: 3, visibility: 'friends', review: 'Olá' });
  });
  it('recarrega conflito preservando apenas os campos realmente editados', () => {
    const initial = listForm(entry);
    const latest = { ...initial, progress: 20, score: 6, review: 'Texto de outra aba' };
    const rebased = rebaseDraft(initial, { ...initial, review: 'Meu rascunho' }, latest);
    expect(rebased.progress).toBe(20);
    expect(listPatch(latest, rebased, 99)).toEqual({
      review: 'Meu rascunho',
      expected_review_id: 99,
    });
  });
  it('não envia campos exclusivos de franquia pelo PATCH de temporada', () => {
    const initial = listForm(entry);
    expect(
      listPatch(
        initial,
        { ...initial, visibility: 'public', favorite: true, score: 7 },
        null,
        true,
      ),
    ).toEqual({ score: 7 });
  });
});
