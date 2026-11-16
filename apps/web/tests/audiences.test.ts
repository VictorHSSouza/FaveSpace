import { expect, it, vi } from 'vitest';
import { allowedAudiences, requireAudience } from '../src/features/profiles/privacy';
import type { Profile } from '../src/types/api';

it('separa audiências pelo tipo de perfil sem presumir acesso quando desconhecido', () => {
  expect(allowedAudiences('public')).toEqual(['public', 'friends', 'close_friends', 'private']);
  expect(allowedAudiences('private')).toEqual(['followers', 'friends', 'close_friends', 'private']);
  expect(allowedAudiences()).toEqual([]);
});
it('revalida o perfil e rejeita audiência incompatível sem alterar o rascunho', async () => {
  const draft = { review: 'Texto não salvo', visibility: 'public' as const };
  const refresh = vi.fn().mockResolvedValue({ data: { visibility: 'private' } as Profile });
  await expect(requireAudience(refresh, [draft.visibility])).rejects.toThrow(
    'rascunho foi preservado',
  );
  expect(draft).toEqual({ review: 'Texto não salvo', visibility: 'public' });
  await expect(
    requireAudience(refresh, ['followers', 'friends', 'close_friends', 'private']),
  ).resolves.toBeUndefined();
  expect(refresh).toHaveBeenCalledTimes(2);
});
it('impede salvar quando não consegue confirmar a privacidade', async () => {
  const failure = new Error('offline');
  await expect(requireAudience(async () => ({ error: failure }), ['private'])).rejects.toBe(
    failure,
  );
  await expect(requireAudience(async () => ({}), ['private'])).rejects.toThrow('confirmar');
});
