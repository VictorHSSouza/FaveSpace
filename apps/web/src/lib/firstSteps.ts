import type { RouteLocationRaw } from 'vue-router';
import type { Achievement } from '@/api/types';
import { useStoredRef } from '@/lib/storage';

/** O que fechar a trilha: não é um passo, e sim o prêmio por todos eles. */
export const TRAIL_END = 'first_steps_done';

/** Como cada passo aparece no cartão da tela inicial: o convite e onde fazê-lo ("Fazer agora"). */
const STEPS: Record<string, { title: string; to: RouteLocationRaw }> = {
  first_anime: {
    title: 'Adicione seu primeiro anime',
    to: { name: 'explore', query: { aba: 'animes' } },
  },
  first_score: {
    title: 'Dê uma nota a um anime',
    to: { name: 'library' },
  },
  first_tier: { title: 'Coloque um anime num tier', to: { name: 'tiers' } },
  first_character: {
    title: 'Avalie um personagem',
    to: { name: 'explore', query: { aba: 'personagens' } },
  },
  first_follow: {
    title: 'Siga alguém',
    to: { name: 'explore', query: { aba: 'pessoas' } },
  },
  first_review: {
    title: 'Escreva uma resenha',
    to: { name: 'library' },
  },
  first_challenge: {
    title: 'Monte um Top num desafio',
    to: { name: 'challenges' },
  },
  profile_bio: {
    title: 'Escreva sua bio',
    to: { name: 'profile', query: { editar: 'perfil' } },
  },
};

export interface FirstStep {
  key: string;
  title: string;
  to: RouteLocationRaw;
  done: boolean;
}

/** "Esconder" o cartão da tela inicial vale só neste aparelho, e para esta conta. */
export const firstStepsHidden = (userId: number) =>
  useStoredRef<boolean>(`favespace.first-steps-hidden.${userId}`, false);

/** Os passos da trilha, na ordem da API, sem o que a fecha nem os que o site não conhece. */
export function firstSteps(achievements: Achievement[]): FirstStep[] {
  return achievements
    .filter((item) => item.group === 'first_steps' && item.key !== TRAIL_END && item.key in STEPS)
    .map((item) => ({ key: item.key, ...STEPS[item.key]!, done: item.earned_at !== null }));
}
