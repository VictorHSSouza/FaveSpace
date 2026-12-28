import { formatDate, pad } from './format';

/** O que a API devolve de uma conclusão: o dia e, só para o dono, o instante em UTC. */
export interface Completion {
  completed_at?: string | null;
  completed_time?: string | null;
}

/** O que os campos de data e hora mostram, no fuso do aparelho. `time` vazio: só o dia. */
export interface CompletionFields {
  day: string;
  time: string;
}

/** Dia e hora de um instante no fuso do aparelho, no formato dos campos do navegador. */
export const localFields = (date: Date): CompletionFields => ({
  day: `${date.getFullYear()}-${pad(date.getMonth() + 1)}-${pad(date.getDate())}`,
  time: `${pad(date.getHours())}:${pad(date.getMinutes())}`,
});

/** Com a hora conhecida, o dia vem do mesmo instante: perto da meia-noite, muda com o fuso. */
export const completionFields = (item: Completion): CompletionFields =>
  item.completed_time
    ? localFields(new Date(item.completed_time))
    : { day: item.completed_at ?? '', time: '' };

/** Valor para a API: o instante quando há hora, só o dia sem ela, `null` sem nada. */
export function completionValue({ day, time }: CompletionFields): string | null {
  if (!day) return null;
  // Sem fuso no texto, o navegador lê a data e a hora no fuso do aparelho.
  return time ? new Date(`${day}T${time}`).toISOString() : day;
}

/** "Terminou em 28/12/2026 às 21:40", só o dia sem a hora, ou vazio sem a data. */
export function completionLabel(item: Completion) {
  const { day, time } = completionFields(item);
  return day ? `Terminou em ${formatDate(day)}${time ? ` às ${time}` : ''}` : '';
}
