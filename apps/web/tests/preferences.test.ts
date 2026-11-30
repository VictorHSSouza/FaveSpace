import { afterEach, describe, expect, it, vi } from 'vitest';
import { nextTick } from 'vue';
import {
  libraryView,
  readPreference,
  sidebarCollapsed,
  isLibraryView,
} from '../src/lib/preferences';
import { pageNumber } from '../src/lib/routeState';

afterEach(() => {
  localStorage.clear();
  vi.restoreAllMocks();
});
describe('visual preferences', () => {
  it('rejects invalid or unavailable storage', () => {
    localStorage.setItem('library-invalid', '["compact"]');
    expect(readPreference('library-invalid', 'diary', isLibraryView)).toBe('diary');
    const valid = (value: unknown): value is boolean => typeof value === 'boolean';
    localStorage.setItem('test', '{invalid');
    expect(readPreference('test', false, valid)).toBe(false);
    localStorage.setItem('test', '"true"');
    expect(readPreference('test', false, valid)).toBe(false);
    localStorage.setItem('test', 'true');
    expect(readPreference('test', false, valid)).toBe(true);
    vi.spyOn(Storage.prototype, 'getItem').mockImplementation(() => {
      throw new Error('Blocked');
    });
    expect(readPreference('test', false, valid)).toBe(false);
  });
  it('persists only the chosen visual mode and sidebar state', async () => {
    libraryView.value = 'diary';
    sidebarCollapsed.value = true;
    await nextTick();
    expect(localStorage.getItem('favespace.library.view')).toBe('"diary"');
    expect(localStorage.getItem('favespace.navigation.collapsed')).toBe('true');
    expect(localStorage.length).toBe(2);
    libraryView.value = 'compact';
    sidebarCollapsed.value = false;
    await nextTick();
  });
  it('keeps the UI usable when saving preferences fails', async () => {
    vi.spyOn(Storage.prototype, 'setItem').mockImplementation(() => {
      throw new Error('Blocked');
    });
    libraryView.value = 'rating';
    await nextTick();
    expect(libraryView.value).toBe('rating');
    libraryView.value = 'compact';
    await nextTick();
  });
});
it('accepts only positive integer page numbers', () => {
  expect(pageNumber('2')).toBe(2);
  for (const value of [0, -1, '1.5', 'NaN', Infinity, undefined, ['2'], ['2', '3']])
    expect(pageNumber(value)).toBe(1);
});
