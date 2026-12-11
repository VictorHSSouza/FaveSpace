/**
 * Lote de descrições colado ou enviado na moderação: aceita `{"items": [...]}` ou a lista
 * direto. A validação de cada item fica com a API, que devolve o erro por item na prévia.
 */
export function parseDescriptionBatch(source: string): { items: unknown[] } | { error: string } {
  if (!source.trim()) return { error: 'Cole o JSON do lote ou envie um arquivo.' };
  let parsed: unknown;
  try {
    parsed = JSON.parse(source);
  } catch {
    return { error: 'O conteúdo não é um JSON válido.' };
  }
  const items = Array.isArray(parsed) ? parsed : (parsed as { items?: unknown } | null)?.items;
  if (!Array.isArray(items)) return { error: 'O JSON precisa ter uma lista "items".' };
  if (!items.length) return { error: 'O lote está vazio.' };
  return { items };
}

export const importStatusLabels = {
  new: 'Novas',
  replace: 'Substituem o texto atual',
  unchanged: 'Sem mudança',
  not_found: 'Não encontradas no catálogo',
  invalid: 'Com erro',
} as const;

/** "AniList 21" / "MAL 7001": como o item foi apontado no lote. */
export const importReference = (item: { anilist_id: number | null; mal_id: number | null }) =>
  item.anilist_id ? `AniList ${item.anilist_id}` : item.mal_id ? `MAL ${item.mal_id}` : 'sem id';
