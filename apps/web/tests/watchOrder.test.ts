import { describe, expect, it } from 'vitest';
import type { LibraryEntry } from '@/api/types';
import { formatDate } from '@/lib/format';
import { entryView, isWatchSort, watchDateLabel } from '@/lib/library';

const entry = (patch: Partial<LibraryEntry> = {}): LibraryEntry => ({
  id: 1,
  user_id: 1,
  franchise_id: 1,
  franchise: { id: 1, title: 'Frieren', title_english: null, image: null },
  status_id: 2,
  status: { id: 2, status: 'Completed' },
  progress: null,
  score: 9,
  favorite: false,
  visibility: 'public',
  started_at: '2024-01-10',
  completed_at: '2024-03-01',
  created_at: '2024-01-10T12:00:00Z',
  updated_at: '2024-03-01T12:00:00Z',
  ...patch,
});

describe('formatDate', () => {
  it('lê AAAA-MM-DD como dia do calendário, sem voltar um dia pelo fuso', () => {
    expect(formatDate('2024-03-01')).toBe('01/03/2024');
    expect(formatDate('2024-01-01')).toBe('01/01/2024');
  });
});

describe('ordem assistida', () => {
  it('reconhece só as ordenações por data', () => {
    expect(isWatchSort('started_at')).toBe(true);
    expect(isWatchSort('completed_at')).toBe(true);
    expect(isWatchSort('updated_at')).toBe(false);
    expect(isWatchSort(undefined)).toBe(false);
  });

  it('descreve a data da ordenação escolhida', () => {
    expect(watchDateLabel(entry(), 'started_at')).toBe('Começou em 10/01/2024');
    expect(watchDateLabel(entry(), 'completed_at')).toBe('Terminou em 01/03/2024');
    expect(watchDateLabel(entry({ completed_at: null }), 'completed_at')).toBe('');
  });

  it('coloca a data nos metadados e numera só quem tem a data', () => {
    const view = entryView(entry(), { sort: 'completed_at' });
    expect(view.meta).toBe('Completo · Terminou em 01/03/2024');
    expect(view.numbered).toBe(true);

    const pending = entryView(
      entry({ completed_at: null, status: { id: 1, status: 'Watching' } }),
      {
        sort: 'completed_at',
      },
    );
    expect(pending.meta).toBe('Assistindo');
    expect(pending.numbered).toBe(false);
  });

  it('fora das datas, tudo continua numerado e sem data nos metadados', () => {
    const view = entryView(entry({ completed_at: null }), { sort: 'score' });
    expect(view.meta).toBe('Completo');
    expect(view.numbered).toBe(true);
  });
});
