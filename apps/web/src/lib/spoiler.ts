/**
 * Um texto marcado como spoiler fica escondido atrás do aviso, menos para quem o escreveu e
 * para quem pediu (na Privacidade) para ver spoilers sem aviso.
 */
export function hidesSpoiler(
  spoiler: boolean | undefined,
  ownerId: number | null | undefined,
  reader: { id: number; show_spoilers?: boolean } | null | undefined,
) {
  if (!spoiler || reader?.show_spoilers) return false;
  return ownerId == null || ownerId !== reader?.id;
}
