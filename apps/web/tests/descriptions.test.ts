import { describe, expect, it } from 'vitest';
import { importReference, parseDescriptionBatch } from '@/lib/descriptions';

describe('parseDescriptionBatch', () => {
  const item = { type: 'anime', anilist_id: 21, language: 'pt-BR', text: 'Sinopse.' };

  it('aceita o objeto com items ou a lista direto', () => {
    expect(parseDescriptionBatch(JSON.stringify({ items: [item] }))).toEqual({ items: [item] });
    expect(parseDescriptionBatch(JSON.stringify([item]))).toEqual({ items: [item] });
  });

  it('explica o que falta antes de chamar a API', () => {
    expect(parseDescriptionBatch('  ')).toEqual({
      error: 'Cole o JSON do lote ou envie um arquivo.',
    });
    expect(parseDescriptionBatch('{items:')).toEqual({ error: 'O conteúdo não é um JSON válido.' });
    expect(parseDescriptionBatch('{"lote": []}')).toEqual({
      error: 'O JSON precisa ter uma lista "items".',
    });
    expect(parseDescriptionBatch('{"items": []}')).toEqual({ error: 'O lote está vazio.' });
  });

  it('mostra como o item foi apontado', () => {
    expect(importReference({ anilist_id: 21, mal_id: null })).toBe('AniList 21');
    expect(importReference({ anilist_id: null, mal_id: 7001 })).toBe('MAL 7001');
  });
});
