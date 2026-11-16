export const visibilityLabels = {
  public: 'Público',
  followers: 'Seguidores',
  friends: 'Amigos',
  close_friends: 'Amigos próximos',
  private: 'Somente eu',
};
export const statusLabel = (value?: string | null) =>
  ({
    Watching: 'Assistindo',
    Completed: 'Concluído',
    'Plan to Watch': 'Quero assistir',
    Dropped: 'Abandonado',
    'On Hold': 'Em pausa',
  })[value ?? ''] ??
  value ??
  'Sem status';
export const score = (value?: number | null) =>
  value == null ? '—' : Number(value).toLocaleString('pt-BR', { maximumFractionDigits: 1 });
export function date(value?: string) {
  if (!value) return '';
  const parsed = new Date(value);
  return Number.isNaN(parsed.getTime())
    ? ''
    : new Intl.DateTimeFormat('pt-BR', {
        day: 'numeric',
        month: 'short',
        hour: '2-digit',
        minute: '2-digit',
      }).format(parsed);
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
