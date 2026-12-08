import { describe, expect, it } from 'vitest';
import { router } from '@/router';
import { animeRoute, ownedEntryRoute } from '@/lib/library';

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
