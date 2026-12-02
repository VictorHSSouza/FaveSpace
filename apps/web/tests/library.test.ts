import { expect, test } from 'vitest';
import type { LibraryEntry } from '@/api/types';
import { entryView } from '@/lib/library';

test('o diário omite versões históricas sem uma resenha atual', () => {
  const entry = {
    id: 1,
    franchise: { id: 1, title: 'Anime' },
    reviews: [{ review: 'Texto histórico', is_current: false }],
  } as LibraryEntry;
  expect(entryView(entry).review).toBe('');
  entry.reviews!.push({ ...entry.reviews![0]!, review: 'Texto atual', is_current: true });
  expect(entryView(entry).review).toBe('Texto atual');
});
