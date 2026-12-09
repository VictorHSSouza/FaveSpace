import { describe, expect, it } from 'vitest';
import { router } from '@/router';
import { animeRoute, ownedEntryRoute } from '@/lib/library';
import { relatedMeta, relationLabel } from '@/lib/seasons';

describe('página do anime no catálogo', () => {
  it('a rota /anime/:id abre a página do catálogo com o id da franquia', () => {
    const resolved = router.resolve(animeRoute(42));
    expect(resolved.fullPath).toBe('/anime/42');
    expect(resolved.name).toBe('anime');
    expect(resolved.params.id).toBe('42');
  });

  it('não aceita ids que não são números', () => {
    expect(router.resolve('/anime/abc').name).not.toBe('anime');
  });

  it('leva quem já tem a franquia para a própria entrada', () => {
    expect(ownedEntryRoute(7, new Set())).toEqual({ name: 'entry', params: { id: 7 } });
  });

  it('fica no catálogo sem entrada ou com a entrada sendo removida', () => {
    expect(ownedEntryRoute(null, new Set())).toBeUndefined();
    expect(ownedEntryRoute(undefined, new Set())).toBeUndefined();
    expect(ownedEntryRoute(7, new Set([7]))).toBeUndefined();
  });
});

describe('franquias relacionadas', () => {
  it('nomeia a ligação do ponto de vista da franquia aberta', () => {
    expect(relationLabel('sequel')).toBe('Continuação');
    expect(relationLabel('prequel')).toBe('Anterior');
    expect(relationLabel('related')).toBe('Relacionada');
  });

  it('mostra o formato e o ano do anime principal quando o catálogo sabe', () => {
    expect(relatedMeta({ type: 'TV', year: 2017 })).toBe('TV · 2017');
    expect(relatedMeta({ type: 'ONA', year: null })).toBe('Web');
    expect(relatedMeta({ type: null, year: undefined })).toBe('');
  });
});
