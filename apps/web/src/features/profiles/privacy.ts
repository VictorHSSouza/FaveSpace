import { useOwnProfileQuery } from './queries';

import type { ContentVisibility, ProfileVisibility } from '../../types/shared';
import type { Profile } from './types';

export const profileLabels = { public: 'Público', private: 'Privado' };
export function allowedAudiences(profile?: ProfileVisibility): ContentVisibility[] {
  if (!profile) return [];
  return [profile === 'public' ? 'public' : 'followers', 'friends', 'close_friends', 'private'];
}
export function useOwnProfile() {
  return useOwnProfileQuery();
}
export async function requireAudience(
  refresh: () => Promise<{ data?: Profile; error?: unknown }>,
  values: ContentVisibility[],
) {
  const result = await refresh();
  if (result.error) throw result.error;
  const allowed = allowedAudiences(result.data?.visibility);
  if (!allowed.length)
    throw new Error('Não foi possível confirmar a privacidade do seu perfil. Tente novamente.');
  if (values.some((value) => !allowed.includes(value)))
    throw new Error(
      'A privacidade do perfil mudou. Seu rascunho foi preservado. Revise as audiências antes de salvar.',
    );
}
