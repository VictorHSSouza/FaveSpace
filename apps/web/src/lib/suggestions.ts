import type { Suggestion } from '@/api/types';

const firstName = (name: string) => name.split(' ')[0] ?? name;

/** "Segue você", "Seguido por Ana e Bia", "Seguido por Ana e +3"… */
export function suggestionReason(reason: Suggestion['reason']) {
  if (reason.type === 'follows_you') return 'Segue você';
  if (reason.type === 'popular') return 'Popular no FaveSpace';
  const names = reason.mutuals.map((person) => firstName(person.name));
  const rest = reason.mutual_count - names.length;
  if (!names.length) return `${reason.mutual_count} em comum`;
  if (rest > 0) return `Seguido por ${names.join(', ')} e +${rest}`;
  return `Seguido por ${names.join(' e ')}`;
}

const KEY = 'favespace:dismissed-suggestions';

/** Sugestões dispensadas ficam neste navegador (no máximo 200). */
export function dismissedSuggestions(): Set<number> {
  try {
    const ids: unknown = JSON.parse(localStorage.getItem(KEY) ?? '[]');
    return new Set(Array.isArray(ids) ? ids.filter((id) => typeof id === 'number') : []);
  } catch {
    return new Set();
  }
}

export function dismissSuggestion(id: number) {
  const ids = [...dismissedSuggestions(), id].slice(-200);
  localStorage.setItem(KEY, JSON.stringify(ids));
}
