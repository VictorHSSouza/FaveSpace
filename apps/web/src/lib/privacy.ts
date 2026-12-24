import type { Visibility } from '@/api/types';
import { useStoredRef } from './storage';

export type ProfileVisibility = 'public' | 'private';

const order: Visibility[] = ['public', 'followers', 'friends', 'close_friends', 'private'];

/** Mesma regra da API: perfil público não usa "seguidores"; privado não usa "todo mundo". */
export const allowedAudiences = (profile: ProfileVisibility = 'public') =>
  order.filter((value) => value !== (profile === 'private' ? 'public' : 'followers'));

/** Na primeira escolha, só três: amigos próximos ainda é uma lista vazia. */
export const starterAudiences = (profile?: ProfileVisibility) =>
  allowedAudiences(profile).filter((value) => value !== 'close_friends');

/** "Agora não" no cartão da tela inicial vale só neste aparelho, e para esta conta. */
export const privacyChoiceHidden = (userId: number) =>
  useStoredRef<boolean>(`favespace.privacy-choice-hidden.${userId}`, false);
