import type { RouteLocationRaw } from 'vue-router';
import type { Achievement } from '@/api/types';
import { useStoredRef } from '@/lib/storage';

/** O que fechar a trilha: não é um passo, e sim o prêmio por todos eles. */
export const TRAIL_END = 'first_steps_done';

/**
 * Como cada passo aparece no cartão da tela inicial: o convite, o passo a passo que "Fazer agora"
 * mostra e o botão que leva ao lugar onde ele se faz. Os nomes entre aspas são os dos botões.
 */
const STEPS: Record<string, { title: string; howTo: string[]; go: string; to: RouteLocationRaw }> =
  {
    first_anime: {
      title: 'Adicione seu primeiro anime',
      howTo: [
        'Em Explorar, procure um anime que você já viu ou quer ver.',
        'Abra a página dele e clique em "Adicionar à biblioteca".',
        'Pronto: ele entra na sua biblioteca, e a nota e o status ficam para depois.',
      ],
      go: 'Ir para Explorar',
      to: { name: 'explore', query: { aba: 'animes' } },
    },
    first_score: {
      title: 'Dê uma nota a um anime',
      howTo: [
        'Na sua biblioteca, abra um anime.',
        'Clique em "Na minha biblioteca" para editar a avaliação.',
        'Escolha a nota em "Sua nota" e salve.',
      ],
      go: 'Ir para a biblioteca',
      to: { name: 'library' },
    },
    first_tier: {
      title: 'Coloque um anime num tier',
      howTo: [
        'Abra a Tier list.',
        'Arraste um anime da biblioteca para um dos tiers.',
        'Ele fica lá até você mudar, e a tier list aparece no seu perfil.',
      ],
      go: 'Ir para a Tier list',
      to: { name: 'tiers' },
    },
    first_character: {
      title: 'Avalie um personagem',
      howTo: [
        'Em Explorar, na aba Personagens, abra um personagem. Também dá pela aba Personagens de um anime.',
        'Clique em "Adicionar aos meus personagens".',
        'Escolha a nota em "Sua nota" e salve.',
      ],
      go: 'Ver personagens',
      to: { name: 'explore', query: { aba: 'personagens' } },
    },
    first_follow: {
      title: 'Siga alguém',
      howTo: [
        'Em Explorar, na aba Pessoas, veja as sugestões ou busque por nome ou @usuário.',
        'Clique em "Seguir" no card ou no perfil da pessoa.',
        'O que ela publicar passa a aparecer no seu feed.',
      ],
      go: 'Encontrar pessoas',
      to: { name: 'explore', query: { aba: 'pessoas' } },
    },
    first_review: {
      title: 'Escreva uma resenha',
      howTo: [
        'Na sua biblioteca, abra um anime.',
        'Na aba "Minha resenha", clique em "Escrever agora".',
        'Escreva do seu jeito, escolha quem pode ler e salve.',
      ],
      go: 'Ir para a biblioteca',
      to: { name: 'library' },
    },
    first_challenge: {
      title: 'Monte um Top num desafio',
      howTo: [
        'Em Desafios, abra um desafio aberto.',
        'Em "Monte seu Top", escolha os personagens na ordem que preferir.',
        'Clique em "Enviar meu Top".',
      ],
      go: 'Ver desafios',
      to: { name: 'challenges' },
    },
    profile_bio: {
      title: 'Escreva sua bio',
      howTo: [
        'O editor do seu perfil abre direto.',
        'Conte em "Bio" o que você gosta de assistir.',
        'Clique em "Salvar".',
      ],
      go: 'Editar perfil',
      to: { name: 'profile', query: { editar: 'perfil' } },
    },
  };

export interface FirstStep {
  key: string;
  title: string;
  howTo: string[];
  go: string;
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
