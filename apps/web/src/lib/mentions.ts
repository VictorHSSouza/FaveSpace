import type { PersonSummary } from '@/api/types';

/**
 * Marcações em comentários. A API guarda `<@id>` no texto; quem escreve vê "@Nome" e quem lê,
 * um link para o perfil com o nome atual.
 */
export const MAX_MENTIONS = 5;
const TOKEN = /<@(\d{1,19})>/g;

export type MentionPiece =
  { type: 'text'; text: string } | { type: 'person'; person: PersonSummary } | { type: 'unknown' };

/** Divide o texto em trechos e pessoas; quem não aparece em `mentions` vira "@alguém". */
export function splitMentions(body: string, mentions: PersonSummary[] = []): MentionPiece[] {
  const people = new Map(mentions.map((person) => [person.id, person]));
  const pieces: MentionPiece[] = [];
  let last = 0;
  for (const match of body.matchAll(TOKEN)) {
    if (match.index > last) pieces.push({ type: 'text', text: body.slice(last, match.index) });
    const person = people.get(Number(match[1]));
    pieces.push(person ? { type: 'person', person } : { type: 'unknown' });
    last = match.index + match[0].length;
  }
  if (last < body.length) pieces.push({ type: 'text', text: body.slice(last) });
  return pieces;
}

/**
 * Troca "@Nome" das pessoas escolhidas por `<@id>`, para enviar. Nomes mais longos primeiro,
 * para "@Ana Lima" não virar "@Ana" + " Lima".
 */
export function toStored(text: string, picked: Pick<PersonSummary, 'id' | 'name'>[]): string {
  const byLength = [...picked].sort((a, b) => b.name.length - a.name.length);
  let result = text;
  for (const person of byLength) result = result.split(`@${person.name}`).join(`<@${person.id}>`);
  return result;
}

/** Quantas pessoas escolhidas ainda estão no texto. */
export function countMentions(text: string, picked: Pick<PersonSummary, 'id' | 'name'>[]): number {
  return new Set([...toStored(text, picked).matchAll(TOKEN)].map((match) => match[1])).size;
}

/** O "@algo" que está sendo digitado antes do cursor, se houver. */
export function mentionQuery(text: string, caret: number): { start: number; query: string } | null {
  const before = text.slice(0, caret);
  const match = /(^|\s)@([\p{L}\p{N}_.-]{0,30})$/u.exec(before);
  if (!match) return null;
  return { start: before.length - match[2].length - 1, query: match[2] };
}

/** Põe "@Nome " no lugar do "@algo" digitado e devolve onde o cursor fica. */
export function insertMention(
  text: string,
  start: number,
  caret: number,
  person: Pick<PersonSummary, 'name'>,
): { text: string; caret: number } {
  const mention = `@${person.name} `;
  return {
    text: text.slice(0, start) + mention + text.slice(caret),
    caret: start + mention.length,
  };
}
