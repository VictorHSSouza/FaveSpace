import { ref, watch } from 'vue';

export type LibraryView = 'compact' | 'diary' | 'rating';
export const isLibraryView = (value: unknown): value is LibraryView =>
  typeof value === 'string' && ['compact', 'diary', 'rating'].includes(value);

export function readPreference<T>(
  key: string,
  fallback: T,
  valid: (value: unknown) => value is T,
): T {
  try {
    const value: unknown = JSON.parse(localStorage.getItem(key) ?? 'null');
    return valid(value) ? value : fallback;
  } catch {
    return fallback;
  }
}

function preference<T>(key: string, fallback: T, valid: (value: unknown) => value is T) {
  const value = ref<T>(readPreference(key, fallback, valid));
  watch(value, (next) => {
    try {
      localStorage.setItem(key, JSON.stringify(next));
    } catch {
      // Preferences are optional when storage is unavailable.
    }
  });
  return value;
}

export const sidebarCollapsed = preference(
  'favespace.navigation.collapsed',
  false,
  (value): value is boolean => typeof value === 'boolean',
);
export const libraryView = preference<LibraryView>(
  'favespace.library.view',
  'compact',
  isLibraryView,
);
