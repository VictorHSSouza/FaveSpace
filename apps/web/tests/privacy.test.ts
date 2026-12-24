import { describe, expect, it } from 'vitest';
import { allowedAudiences, starterAudiences } from '@/lib/privacy';

describe('quem pode ver', () => {
  it('segue a regra da API para perfil público e privado', () => {
    expect(allowedAudiences('public')).toEqual(['public', 'friends', 'close_friends', 'private']);
    expect(allowedAudiences('private')).toEqual([
      'followers',
      'friends',
      'close_friends',
      'private',
    ]);
  });

  it('na primeira escolha oferece só três', () => {
    expect(starterAudiences()).toEqual(['public', 'friends', 'private']);
    expect(starterAudiences('private')).toEqual(['followers', 'friends', 'private']);
  });
});
