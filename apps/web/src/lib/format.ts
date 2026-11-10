export const statusLabel = (value?: string) =>
  ({
    Watching: 'Assistindo',
    Completed: 'Concluído',
    'Plan to Watch': 'Quero assistir',
    Dropped: 'Abandonado',
    'On Hold': 'Em pausa',
  })[value || ''] ||
  value ||
  'Sem status';
export function date(value: string) {
  return new Intl.DateTimeFormat('pt-BR', { day: 'numeric', month: 'short' }).format(
    new Date(value),
  );
}
export function score(value?: number | null) {
  return value == null ? '—' : Number(value).toLocaleString('pt-BR', { maximumFractionDigits: 1 });
}
export function safeUrl(value?: string | null) {
  if (!value) return undefined;
  try {
    const url = new URL(value);
    return ['http:', 'https:'].includes(url.protocol) ? url.href : undefined;
  } catch {
    return undefined;
  }
}
