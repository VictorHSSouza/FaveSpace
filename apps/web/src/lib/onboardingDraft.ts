import type { Franchise, Visibility } from '@/api/types';
import { audiences } from './format';

/**
 * Rascunho da escolha inicial de animes, para atualizar a página no meio não perder tudo. Fica no
 * navegador, numa chave com o id da conta, e some ao concluir, ao pular, ao fechar e ao sair da
 * conta. Guarda só ids, notas, quem pode ver e o necessário para mostrar o cartão (nome e capa).
 */
const PREFIX = 'favespace.onboarding-draft.';

export type DraftFranchise = Pick<Franchise, 'id' | 'title' | 'title_english' | 'image'>;

export interface OnboardingDraft {
  step: 1 | 2 | 3 | 4;
  chosen: DraftFranchise[];
  /** Nota por franquia ('' = sem nota). */
  scores: Record<number, string>;
  following: number[];
  audience?: Visibility;
}

const isId = (value: unknown): value is number => Number.isInteger(value) && (value as number) > 0;
const isText = (value: unknown) => typeof value === 'string';
const isOptionalText = (value: unknown) => value === undefined || value === null || isText(value);

function isFranchise(value: unknown): value is DraftFranchise {
  const item = value as Record<string, unknown> | null;
  return (
    !!item &&
    isId(item.id) &&
    isText(item.title) &&
    isOptionalText(item.title_english) &&
    isOptionalText(item.image)
  );
}

/** Lê o rascunho; qualquer coisa estranha vale como sem rascunho. */
export function loadDraft(userId: number, maxChosen: number): OnboardingDraft | null {
  try {
    const raw = JSON.parse(localStorage.getItem(PREFIX + userId) ?? 'null') as Record<
      string,
      unknown
    > | null;
    if (!raw || ![1, 2, 3, 4].includes(raw.step as number)) return null;
    const chosen = Array.isArray(raw.chosen) ? raw.chosen.filter(isFranchise) : [];
    const scores: Record<number, string> = {};
    for (const [id, score] of Object.entries((raw.scores ?? {}) as Record<string, unknown>)) {
      if (isId(Number(id)) && isText(score)) scores[Number(id)] = score;
    }
    const following = Array.isArray(raw.following) ? raw.following.filter(isId) : [];
    return {
      step: raw.step as OnboardingDraft['step'],
      chosen: chosen.slice(0, maxChosen).map(({ id, title, title_english, image }) => ({
        id,
        title,
        title_english,
        image,
      })),
      scores,
      following,
      ...(isText(raw.audience) &&
        (raw.audience as string) in audiences && { audience: raw.audience as Visibility }),
    };
  } catch {
    return null;
  }
}

export function saveDraft(userId: number, draft: OnboardingDraft) {
  try {
    localStorage.setItem(PREFIX + userId, JSON.stringify(draft));
  } catch {
    /* armazenamento cheio ou indisponível: segue sem rascunho */
  }
}

export function clearDraft(userId: number) {
  try {
    localStorage.removeItem(PREFIX + userId);
  } catch {
    /* ignora */
  }
}

/** Ao sair da conta: num computador dividido, a próxima pessoa não vê o que a outra escolheu. */
export function clearAllDrafts() {
  try {
    for (const key of Object.keys(localStorage)) {
      if (key.startsWith(PREFIX)) localStorage.removeItem(key);
    }
  } catch {
    /* ignora */
  }
}
