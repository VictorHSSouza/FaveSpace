export interface Reader {
  id: number;
  show_spoilers?: boolean;
  hidden_review_franchise_ids?: number[];
}

/** O que se sabe do texto: se foi marcado como spoiler, quem escreveu e de que anime fala. */
export interface GuardedText {
  spoiler?: boolean;
  ownerId?: number | null;
  franchiseId?: number | null;
}

/** A pessoa escondeu as resenhas deste anime, e esta não é dela. */
export const hidesReview = (
  { ownerId, franchiseId }: GuardedText,
  reader: Reader | null | undefined,
): boolean =>
  franchiseId != null &&
  (ownerId == null || ownerId !== reader?.id) &&
  !!reader?.hidden_review_franchise_ids?.includes(franchiseId);

/**
 * O aviso que entra no lugar de um texto, ou vazio se ele pode aparecer. Vale para o que foi
 * marcado como spoiler, menos para quem pediu (nas configurações) para ver sem aviso, e para as
 * resenhas dos animes que a pessoa escolheu esconder. O próprio texto sempre aparece.
 */
export function textNotice(text: GuardedText, reader: Reader | null | undefined): string {
  if (text.ownerId != null && text.ownerId === reader?.id) return '';
  if (hidesReview(text, reader)) return 'Resenha escondida';
  return text.spoiler && !reader?.show_spoilers ? 'Contém spoiler' : '';
}
