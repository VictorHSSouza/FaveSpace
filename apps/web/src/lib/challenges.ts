import type { Challenge, Character } from '@/api/types';
import { originTitle } from './format';

/** Personagem guardado no rascunho do Top (o suficiente para mostrar). */
export type DraftCharacter = Pick<
  Character,
  'id' | 'name' | 'name_kanji' | 'image' | 'origin_title' | 'origin_title_english'
>;
/** Um grupo do rascunho: `group_size` posições, vazias até a pessoa escolher. */
export type DraftGroup = (DraftCharacter | null)[];

/** "Top 5 de casais", "Top 3 personagens"… */
export function challengeFormat(challenge: Pick<Challenge, 'group_size' | 'max_picks'>) {
  const unit =
    challenge.group_size === 1
      ? 'personagens'
      : challenge.group_size === 2
        ? 'duplas'
        : challenge.group_size === 3
          ? 'trios'
          : `grupos de ${challenge.group_size}`;
  return `Top ${challenge.max_picks} de ${unit}`;
}

/** Nome do filtro pelo tamanho do grupo: "Personagens", "Duplas", "Trios"… */
export const groupKind = (size: number) =>
  size === 1 ? 'Personagens' : size === 2 ? 'Duplas' : size === 3 ? 'Trios' : `Grupos de ${size}`;

/** "termina hoje", "termina amanhã", "termina em 3 dias" (em dias do calendário); nulo sem data ou já encerrado. */
export function timeLeft(endsAt: string | null, now = new Date()) {
  if (!endsAt) return null;
  const end = new Date(endsAt);
  if (end <= now) return null;
  const day = (date: Date) =>
    new Date(date.getFullYear(), date.getMonth(), date.getDate()).getTime();
  const days = Math.round((day(end) - day(now)) / 86_400_000);
  if (days === 0) return 'termina hoje';
  if (days === 1) return 'termina amanhã';
  return `termina em ${days} dias`;
}

/** "Subaru & Emilia". */
export const groupName = (characters: Pick<Character, 'name'>[]) =>
  characters.map((character) => character.name).join(' & ');

/** "Re:ZERO" ou "Re:ZERO · Steins;Gate" quando o grupo mistura obras. */
export const groupOrigin = (characters: Parameters<typeof originTitle>[0][]) =>
  [...new Set(characters.map(originTitle).filter(Boolean))].join(' · ');

/** Mesma chave da API: ids em ordem crescente (A & B = B & A). */
export const groupKey = (ids: number[]) => [...ids].sort((a, b) => a - b).join('-');

export const emptyGroup = (size: number): DraftGroup => Array.from({ length: size }, () => null);

/**
 * O que impede de enviar o Top, ou `''` se está tudo certo. Grupos totalmente vazios
 * são ignorados; os incompletos, repetidos ou com o mesmo personagem duas vezes, não.
 */
export function draftProblem(groups: DraftGroup[]) {
  const filled = groups.filter((group) => group.some(Boolean));
  if (!filled.length) return 'Escolha pelo menos uma posição.';
  const keys = new Set<string>();
  for (const [index, group] of filled.entries()) {
    if (group.some((member) => !member)) return `Complete a ${index + 1}ª posição.`;
    const ids = group.map((member) => member!.id);
    if (new Set(ids).size !== ids.length)
      return `A ${index + 1}ª posição repete o mesmo personagem.`;
    const key = groupKey(ids);
    if (keys.has(key)) return `A ${index + 1}ª posição repete uma escolha anterior.`;
    keys.add(key);
  }
  return '';
}

/** Corpo do PUT: só os grupos preenchidos, na ordem do Top. */
export const draftPayload = (groups: DraftGroup[]) =>
  groups
    .filter((group) => group.every(Boolean))
    .map((group) => ({ character_ids: group.map((member) => member!.id) }));
